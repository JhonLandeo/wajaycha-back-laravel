<?php

declare(strict_types=1);

namespace App\Services\Recap;

/**
 * El "consejero" del recap anual.
 *
 * A diferencia del coach conversacional (ADR-0009, que narra y no aconseja), este
 * recap SÍ recomienda. La condición para que sea confiable es la misma que hizo
 * falta allá: la recomendación es determinista y está anclada a las cifras del
 * año. No hay LLM opinando ni consejo financiero genérico ("invertí en X"): solo
 * una palanca concreta y una meta que se desprende de sus propios números.
 *
 * Devuelve pocas y accionables. Si no hay nada que valga la pena, devuelve vacío:
 * inventar un consejo para llenar la pantalla es justo lo que no se hace.
 */
final class RecommendationEngine
{
    private const GIVING_THRESHOLD = 8.0;
    private const SAVINGS_TARGET = 10.0;
    private const MAX = 3;

    /**
     * @param  array{income: float, expense: float, net: float, savings_rate: float|null, movements: int, months_active: int, giving?: float}  $totals
     * @param  array<string, mixed>|null  $previous
     * @param  list<array{id: int, name: string, amount: float}>  $categories
     * @return list<array{key: string, kind: string, title: string, reason: string, target: string, monthly_impact: float|null}>
     */
    public function forYear(int $year, array $totals, ?array $previous, array $categories): array
    {
        $income = (float) $totals['income'];
        $expense = (float) $totals['expense'];
        $net = (float) $totals['net'];
        $rate = $totals['savings_rate'];
        $nextYear = $year + 1;

        $strengths = [];
        $adjustments = [];

        // Primero lo bueno: la generosidad se nombra como fortaleza, no como
        // problema. Si el usuario quiere, el techo es una opción, no una orden.
        $giving = isset($totals['giving']) ? (float) $totals['giving'] : $this->amountFor($categories, ['regalos y detalles', 'donaciones']);

        if ($expense > 0.0 && $giving > 0.0) {
            $givingShare = round($giving / $expense * 100, 1);

            if ($givingShare >= self::GIVING_THRESHOLD) {
                $ceiling = 0.10 * $expense;
                $strengths[] = [
                    'key' => 'giving',
                    'kind' => 'fortaleza',
                    'title' => 'Tu generosidad',
                    'reason' => "El {$givingShare}% de tu gasto del {$year} ({$this->money($giving)}) fue en regalos y donaciones.",
                    'target' => $giving > $ceiling
                        ? "Mantenela en {$nextYear}; si querés un techo del 10%, liberarías ~{$this->money($giving - $ceiling)}."
                        : "Mantenela en {$nextYear}: está por debajo del 10% de tu gasto.",
                    'monthly_impact' => null,
                ];
            }
        }

        $savingsDelta = $previous['savings_rate_delta'] ?? null;

        if (is_numeric($savingsDelta) && (float) $savingsDelta > 0.0) {
            $previousYear = (int) ($previous['year'] ?? $year - 1);
            $strengths[] = [
                'key' => 'progress',
                'kind' => 'fortaleza',
                'title' => 'Vas mejor',
                'reason' => 'Mejoraste tu tasa de ahorro '.$this->number((float) $savingsDelta).' puntos contra '.$previousYear.'.',
                'target' => 'Sostené el rumbo en '.$nextYear.'.',
                'monthly_impact' => null,
            ];
        }

        // Después la palanca principal. Un déficit manda; si no hay, pero el
        // ahorro es bajo, se apunta al objetivo del 10%.
        if ($net < 0.0) {
            $monthly = round(abs($net) / 12, 0);
            $adjustments[] = [
                'key' => 'deficit',
                'kind' => 'ajuste',
                'title' => "Cerrar {$nextYear} en positivo",
                'reason' => "En {$year} gastaste {$this->money(abs($net))} más de lo que ingresaste.",
                'target' => "Meta: déficit 0, bajando ~{$this->money($monthly)} por mes.",
                'monthly_impact' => $monthly,
            ];
        } elseif ($rate !== null && $rate < self::SAVINGS_TARGET) {
            $targetNet = self::SAVINGS_TARGET / 100 * $income;
            $gap = max(0.0, $targetNet - $net);
            $monthly = round($gap / 12, 0);
            $adjustments[] = [
                'key' => 'savings',
                'kind' => 'ajuste',
                'title' => 'Subir tu colchón',
                'reason' => 'Ahorraste '.$this->number((float) $rate).'% en '.$year.'.',
                'target' => "Meta: llegar al 10% en {$nextYear}".($monthly > 0.0 ? " (~{$this->money($monthly)} por mes)" : '').'.',
                'monthly_impact' => $monthly > 0.0 ? $monthly : null,
            ];
        }

        $recommendations = array_merge($strengths, $adjustments);

        return array_slice($recommendations, 0, self::MAX);
    }

    /**
     * @param  list<array{id: int, name: string, amount: float}>  $categories
     * @param  list<string>  $needles
     */
    private function amountFor(array $categories, array $needles): float
    {
        $total = 0.0;

        foreach ($categories as $category) {
            $name = mb_strtolower($category['name']);

            foreach ($needles as $needle) {
                if (str_contains($name, $needle)) {
                    $total += (float) $category['amount'];

                    break;
                }
            }
        }

        return $total;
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
