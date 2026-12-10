<?php

declare(strict_types=1);

namespace App\Services\Recap;

use Illuminate\Support\Str;

/**
 * El "asesor" del recap: un análisis con lentes de libros, calculado sobre las
 * cifras del año. No es un LLM opinando — es determinista y cada frase cita el
 * dato que la sostiene, para que sea verificable (la misma idea de la ADR-0009,
 * aplicada a un recap que sí puede recomendar).
 *
 * Cada bloque es { lens, title, text, tone }. Las lentes son las que pidió el
 * dueño: Pareto 80/20, The Psychology of Money, Your Money or Your Life, The
 * Millionaire Next Door, Pagarte primero, margen de error y gasto consciente.
 */
final class CoachAnalysisBuilder
{
    /** Horas de trabajo al año que se asumen para el lente de "tiempo de vida". */
    private const WORK_HOURS_PER_YEAR = 2080;

    /**
     * @param  array{
     *     year: int,
     *     income: float,
     *     consumption: float,
     *     result: float,
     *     savings_rate: float|null,
     *     categories: list<array{id: int, name: string, amount: float}>,
     *     series: list<array<string, mixed>>,
     *     fixed_vs_flexible: array{fixed: float, flexible: float, fixed_share: float, flexible_share: float},
     *     plan: array{enough_monthly: float|null, savings_target_pct: int, giving_cap_pct: int, emergency_months: int, emergency_fund_balance: float|null},
     * }  $facts
     * @return list<array{lens: string, title: string, text: string, tone: string}>
     */
    public function build(array $facts): array
    {
        $income = (float) $facts['income'];
        $consumption = (float) $facts['consumption'];
        $categories = $facts['categories'];
        $plan = $facts['plan'];

        $blocks = [];

        if ($income <= 0.0 || $consumption <= 0.0 || $categories === []) {
            return [];
        }

        $blocks[] = $this->pareto($categories, $consumption);

        $housel = $this->housel($facts);

        if ($housel !== null) {
            $blocks[] = $housel;
        }

        $lifeEnergy = $this->lifeEnergy($categories[0], $income);
        $blocks[] = $lifeEnergy;

        $blocks[] = $this->payYourselfFirst($income, $facts['savings_rate'], $plan);

        $blocks[] = $this->marginOfSafety($plan, $consumption);

        $conscious = $this->consciousSpending($categories, $consumption, $facts['fixed_vs_flexible']);

        if ($conscious !== null) {
            $blocks[] = $conscious;
        }

        return $blocks;
    }

    /**
     * @param  list<array{id: int, name: string, amount: float}>  $categories
     * @return array{lens: string, title: string, text: string, tone: string}
     */
    private function pareto(array $categories, float $consumption): array
    {
        $cumulative = 0.0;
        $count = 0;

        foreach ($categories as $category) {
            $cumulative += (float) $category['amount'];
            $count++;

            if ($cumulative / $consumption >= 0.8) {
                break;
            }
        }

        $total = count($categories);
        $top = $categories[0];
        $topShare = round((float) $top['amount'] / $consumption * 100, 1);

        return [
            'lens' => 'Pareto 80/20',
            'title' => 'Dónde está tu plata',
            'text' => "Solo {$count} de {$total} categorías explican el 80% de tu consumo. La más pesada: {$top['name']} ({$topShare}%). No optimices las migas: el juego está en esas pocas.",
            'tone' => 'neutral',
        ];
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array{lens: string, title: string, text: string, tone: string}|null
     */
    private function housel(array $facts): ?array
    {
        $series = $facts['series'];
        $first = null;

        foreach ($series as $year) {
            if (($year['is_partial'] ?? false) === false && (int) ($year['months_active'] ?? 0) >= 12) {
                $first = $year;

                break;
            }
        }

        if ($first === null || (float) $first['income'] <= 0.0) {
            return null;
        }

        $incomeGrowth = round(((float) $facts['income'] - (float) $first['income']) / (float) $first['income'] * 100, 0);
        $consumptionGrowth = round(((float) $facts['consumption'] - (float) $first['consumption']) / (float) $first['consumption'] * 100, 0);
        $averageRate = $this->averageSavingsRate($series);

        return [
            'lens' => 'The Psychology of Money',
            'title' => 'Ganar y conservar',
            'text' => "Entre {$first['year']} y {$facts['year']} tu ingreso creció +{$incomeGrowth}% y tu consumo +{$consumptionGrowth}%. Ganar y conservar son habilidades distintas: tu tasa de ahorro promedio fue {$averageRate}%.",
            'tone' => 'bad',
        ];
    }

    /**
     * @param  array{id: int, name: string, amount: float}  $top
     * @return array{lens: string, title: string, text: string, tone: string}
     */
    private function lifeEnergy(array $top, float $income): array
    {
        $months = round((float) $top['amount'] / ($income / 12), 1);
        $hourly = $income / self::WORK_HOURS_PER_YEAR;
        $hours = (int) round((float) $top['amount'] / $hourly);
        $days = (int) round($hours / 8);

        return [
            'lens' => 'Your Money or Your Life',
            'title' => 'Tu tiempo de vida',
            'text' => "Tu mayor gasto, {$top['name']}, equivale a {$months} meses de tu ingreso — unas {$hours} horas de trabajo, o ~{$days} días (a 2.080 h/año).",
            'tone' => 'neutral',
        ];
    }

    /**
     * @param  array{enough_monthly: float|null, savings_target_pct: int, giving_cap_pct: int, emergency_months: int, emergency_fund_balance: float|null}  $plan
     * @return array{lens: string, title: string, text: string, tone: string}
     */
    private function payYourselfFirst(float $income, ?float $savingsRate, array $plan): array
    {
        $target = (int) $plan['savings_target_pct'];
        $monthly = round($income * $target / 100 / 12, 0);
        $actual = $savingsRate === null ? 'sin dato' : $this->number($savingsRate).'%';

        return [
            'lens' => 'Pagate primero',
            'title' => 'El 10% antes de gastar',
            'text' => "Si te pagaras el {$target}% antes de tocar la plata, serían ".$this->money($monthly)." por mes (".$this->money($monthly * 12)." al año). Hoy tu tasa real es {$actual}.",
            'tone' => 'neutral',
        ];
    }

    /**
     * @param  array{enough_monthly: float|null, savings_target_pct: int, giving_cap_pct: int, emergency_months: int, emergency_fund_balance: float|null}  $plan
     * @return array{lens: string, title: string, text: string, tone: string}
     */
    private function marginOfSafety(array $plan, float $consumption): array
    {
        $months = (int) $plan['emergency_months'];
        $avgMonthly = $consumption / 12;
        $target = $months * $avgMonthly;
        $balance = $plan['emergency_fund_balance'];

        if ($balance === null) {
            return [
                'lens' => 'Margen de error',
                'title' => 'Sin colchón cargado',
                'text' => "No cargaste tu colchón. La meta son {$months} meses de consumo: ".$this->money($target).". Sin ese margen, un mes malo se vuelve deuda.",
                'tone' => 'bad',
            ];
        }

        $covered = $avgMonthly > 0.0 ? round($balance / $avgMonthly, 1) : 0.0;
        $missing = max(0.0, $target - $balance);

        return [
            'lens' => 'Margen de error',
            'title' => 'Tu colchón',
            'text' => "Tu colchón cubre {$covered} meses. El objetivo son {$months}".($missing > 0.0 ? ", te faltan ".$this->money($missing)."." : " y estás cubierto."),
            'tone' => $missing > 0.0 ? 'bad' : 'good',
        ];
    }

    /**
     * @param  list<array{id: int, name: string, amount: float}>  $categories
     * @param  array{fixed: float, flexible: float, fixed_share: float, flexible_share: float}  $fixedFlexible
     * @return array{lens: string, title: string, text: string, tone: string}|null
     */
    private function consciousSpending(array $categories, float $consumption, array $fixedFlexible): ?array
    {
        $recurring = 0.0;

        foreach ($categories as $category) {
            $name = Str::ascii(mb_strtolower($category['name']));

            if (str_contains($name, 'gimnasio') || str_contains($name, 'suscripciones')) {
                $recurring += (float) $category['amount'];
            }
        }

        if ($recurring <= 0.0) {
            return null;
        }

        return [
            'lens' => 'Gasto consciente',
            'title' => 'Lo que podés recortar',
            'text' => 'Tu gasto flexible es '.$this->money($fixedFlexible['flexible']).' ('.$this->number($fixedFlexible['flexible_share']).'% del consumo). Solo gym y suscripciones: ~'.$this->money($recurring / 12).' por mes. Recortá sin piedad lo que no amás.',
            'tone' => 'neutral',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $series
     */
    private function averageSavingsRate(array $series): string
    {
        $rates = array_values(array_filter(
            array_map(static fn (array $year): ?float => isset($year['savings_rate']) ? (float) $year['savings_rate'] : null, $series),
            static fn (?float $rate): bool => $rate !== null,
        ));

        if ($rates === []) {
            return '0';
        }

        return $this->number(array_sum($rates) / count($rates));
    }

    private function money(float $amount): string
    {
        return 'S/ '.number_format($amount, 0, '.', ',');
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }
}
