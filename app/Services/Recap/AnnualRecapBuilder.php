<?php

declare(strict_types=1);

namespace App\Services\Recap;

use Illuminate\Support\Str;

/**
 * El "Wrapped" del año, calculado desde valores.
 *
 * No abre conexión ni toca un modelo: todo llega como argumento, igual que
 * {@see \App\Services\Pareto\ParetoReportBuilder}. Así la clasificación, las
 * proporciones, los drivers y los arquetipos se prueban con un fixture.
 *
 * La decisión central es separar **consumo** de **ahorro, deuda y
 * transferencias**. El "gasto" bruto mezcla las cuatro cosas, y leerlo como
 * consumo convierte "pasé plata a mi ahorro" en un gasto y hunde la tasa de
 * ahorro. El número que importa es el RESULTADO: ingreso menos consumo.
 *
 * La clasificación va por nombre de categoría (no por id) porque el árbol es de
 * cada usuario; los nombres son el vocabulario estable.
 */
final class AnnualRecapBuilder
{
    private const MIN_CONSUMPTION = 500.0;
    private const MIN_MONTHS = 2;
    private const MIN_MOVEMENTS = 20;
    private const MAX_ARCHETYPES = 3;

    /** @var list<string> */
    private const SAVINGS = ['ahorro', 'fondo de emergencia', 'inversiones'];

    /** @var list<string> */
    private const DEBT = ['pago de prestamos', 'pago de tarjeta'];

    /** @var list<string> */
    private const TRANSFERS = [
        'entre cuentas propias',
        'prestamos (a terceros)',
        'favores (por reembolsar)',
        'deudas / prestamos recibidos',
        'transferencias',
    ];

    /** Categorías de consumo que son estructura y no decisión. */
    /** @var list<string> */
    private const FIXED = [
        'alquiler', 'hipoteca', 'luz', 'agua', '🔥 gas', 'internet', 'telefon', 'seguro',
        'mantenimiento (reparaciones)', 'supermercado', 'transporte publico', 'combustible',
        'hijos', 'mascotas', 'educacion', 'salud',
    ];

    public function __construct(
        private readonly ArchetypeClassifier $archetypes,
        private readonly RecommendationEngine $recommendations,
        private readonly HeadlineEngine $headlines,
        private readonly CoachAnalysisBuilder $analysis,
    ) {}

    /**
     * @param  array<int, list<array{id: int, name: string, type: string, amount: float}>>  $categoryTotalsByYear
     * @param  array<int, array{movements: int, months_active: int}>  $activityByYear
     * @param  array<int, array{family: float, world: float}>  $givingSplit
     * @param  array{enough_monthly: float|null, savings_target_pct: int, giving_cap_pct: int, emergency_months: int, emergency_fund_balance: float|null}  $plan
     * @return array<string, mixed>
     */
    public function build(
        int $year,
        array $categoryTotalsByYear,
        array $activityByYear,
        array $givingSplit,
        array $plan,
        int $currentCalendarYear,
    ): array {
        $current = $this->classify($categoryTotalsByYear[$year] ?? []);
        $activity = $activityByYear[$year] ?? ['movements' => 0, 'months_active' => 0];

        $income = $current['income'];
        $consumption = $current['consumption'];
        $result = round($income - $consumption, 2);
        $savingsRate = $income > 0.0 ? $this->pct(($income - $consumption) / $income * 100) : null;

        $categories = $current['categories'];
        usort($categories, static fn (array $a, array $b): int => $b['amount'] <=> $a['amount']);

        $topCategories = array_map(
            static fn (array $category): array => [
                'id' => (int) $category['id'],
                'name' => (string) $category['name'],
                'amount' => round((float) $category['amount'], 2),
                'share' => $consumption > 0.0 ? round((float) $category['amount'] / $consumption * 100, 1) : 0.0,
            ],
            array_slice($categories, 0, 6),
        );

        $buckets = $this->buckets($categories);

        if (isset($givingSplit[$year])) {
            $buckets['giving'] = (float) $givingSplit[$year]['world'];
            $buckets['family'] = (float) $givingSplit[$year]['family'];
        }

        $eligible = $consumption >= self::MIN_CONSUMPTION
            && (int) $activity['months_active'] >= self::MIN_MONTHS
            && (int) $activity['movements'] >= self::MIN_MOVEMENTS;

        $archetypes = $eligible
            ? array_slice($this->archetypes->classify(
                amounts: $buckets,
                totalExpense: $consumption,
                topCategory: $topCategories[0]['name'] ?? null,
                year: $year,
            ), 0, self::MAX_ARCHETYPES)
            : [];

        $previous = $this->previous($year, $categoryTotalsByYear, $activityByYear);
        $drivers = $this->drivers($categories, $categoryTotalsByYear[$year - 1] ?? []);

        $givingShare = $consumption > 0.0 ? $buckets['giving'] / $consumption * 100 : 0.0;
        $headline = $this->headlines->forYear([
            'year' => $year,
            'result' => $result,
            'savings_rate' => $savingsRate,
            'savings_net' => $current['savings'],
            'top_driver' => $drivers[0] ?? null,
            'top_category' => $topCategories[0] ?? null,
            'giving_share' => $givingShare,
        ]);
        $planProgress = $this->planProgress(
            $plan,
            $income,
            $consumption,
            $result,
            $savingsRate,
            $buckets['giving'],
            (int) $activity['months_active'],
        );

        $recommendations = $this->recommendations->forYear(
            $year,
            [
                'income' => $income,
                'expense' => $consumption,
                'net' => $result,
                'savings_rate' => $savingsRate,
                'giving' => $buckets['giving'],
                'movements' => (int) $activity['movements'],
                'months_active' => (int) $activity['months_active'],
            ],
            $previous === null ? null : [
                'year' => $previous['year'],
                'savings_rate_delta' => $previous['savings_rate_delta'],
            ],
            $categories,
        );

        $fixedVsFlexible = $this->fixedVsFlexible($categories, $consumption);
        $yearlyComparison = $this->series($categoryTotalsByYear, $activityByYear, $currentCalendarYear);
        $analysis = $this->analysis->build([
            'year' => $year,
            'income' => $income,
            'consumption' => $consumption,
            'result' => $result,
            'savings_rate' => $savingsRate,
            'categories' => $categories,
            'series' => $yearlyComparison,
            'fixed_vs_flexible' => $fixedVsFlexible,
            'plan' => $plan,
        ]);

        return [
            'year' => $year,
            'in_progress' => $year === $currentCalendarYear,
            'has_data' => (int) $activity['movements'] > 0,
            'headline' => $headline,
            'plan' => $plan,
            'plan_progress' => $planProgress,
            'totals' => [
                'income' => round($income, 2),
                'consumption' => round($consumption, 2),
                'result' => $result,
                'savings_rate' => $savingsRate,
                'savings' => round($current['savings'], 2),
                'debt' => round($current['debt'], 2),
                'transfers' => round($current['transfers'], 2),
                'movements' => (int) $activity['movements'],
                'months_active' => (int) $activity['months_active'],
                'avg_monthly_consumption' => round($consumption / max(1, (int) $activity['months_active']), 2),
            ],
            'previous' => $previous,
            'drivers' => $drivers,
            'fixed_vs_flexible' => $fixedVsFlexible,
            'yearly_comparison' => $yearlyComparison,
            'analysis' => $analysis,
            'top_categories' => $topCategories,
            'archetypes' => $archetypes,
            'recommendations' => $recommendations,
            'primary' => $archetypes[0] ?? null,
        ];
    }

    /**
     * Reparte los montos de un año en consumo, ingreso, ahorro, deuda y
     * transferencias. Ahorro/deuda/transferencias se netean: un retiro de ahorro
     * resta, un pago de deuda suma.
     *
     * @param  list<array{id: int, name: string, type: string, amount: float}>  $rows
     * @return array{income: float, consumption: float, savings: float, debt: float, transfers: float, categories: list<array{id: int, name: string, amount: float}>}
     */
    private function classify(array $rows): array
    {
        $income = 0.0;
        $consumption = 0.0;
        $savings = 0.0;
        $debt = 0.0;
        $transfers = 0.0;
        $categories = [];

        foreach ($rows as $row) {
            $name = Str::ascii(mb_strtolower($row['name']));
            $amount = (float) $row['amount'];
            $isExpense = $row['type'] === 'expense';

            if ($this->matches($name, self::SAVINGS)) {
                $savings += $isExpense ? $amount : -$amount;

                continue;
            }

            if ($this->matches($name, self::DEBT)) {
                $debt += $isExpense ? $amount : -$amount;

                continue;
            }

            if ($this->matches($name, self::TRANSFERS)) {
                $transfers += $isExpense ? $amount : -$amount;

                continue;
            }

            if ($isExpense) {
                $consumption += $amount;
                $categories[] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'amount' => $amount];
            } else {
                $income += $amount;
            }
        }

        return [
            'income' => $income,
            'consumption' => $consumption,
            'savings' => $savings,
            'debt' => $debt,
            'transfers' => $transfers,
            'categories' => $categories,
        ];
    }

    /**
     * @param  array<int, list<array{id: int, name: string, type: string, amount: float}>>  $categoryTotalsByYear
     * @param  array<int, array{movements: int, months_active: int}>  $activityByYear
     * @return array<string, mixed>|null
     */
    private function previous(int $year, array $categoryTotalsByYear, array $activityByYear): ?array
    {
        if (! isset($activityByYear[$year - 1]) || (int) $activityByYear[$year - 1]['movements'] === 0) {
            return null;
        }

        $previous = $this->classify($categoryTotalsByYear[$year - 1] ?? []);
        $current = $this->classify($categoryTotalsByYear[$year] ?? []);

        $previousIncome = $previous['income'];
        $previousConsumption = $previous['consumption'];
        $previousResult = $previousIncome - $previousConsumption;
        $previousRate = $previousIncome > 0.0 ? $this->pct(($previousIncome - $previousConsumption) / $previousIncome * 100) : null;
        $currentRate = $current['income'] > 0.0 ? $this->pct(($current['income'] - $current['consumption']) / $current['income'] * 100) : null;

        return [
            'year' => $year - 1,
            'income' => round($previousIncome, 2),
            'consumption' => round($previousConsumption, 2),
            'result' => round($previousResult, 2),
            'savings_rate' => $previousRate,
            'income_delta_pct' => $previousIncome > 0.0 ? $this->pct(($current['income'] - $previousIncome) / $previousIncome * 100) : null,
            'consumption_delta_pct' => $previousConsumption > 0.0 ? $this->pct(($current['consumption'] - $previousConsumption) / $previousConsumption * 100) : null,
            'result_delta' => round(($current['income'] - $current['consumption']) - $previousResult, 2),
            'savings_rate_delta' => ($previousRate !== null && $currentRate !== null) ? $this->pct($currentRate - $previousRate) : null,
        ];
    }

    /**
     * Qué cambió en el consumo contra el año anterior: las tres categorías que
     * más se movieron, por valor absoluto del cambio.
     *
     * @param  list<array{id: int, name: string, amount: float}>  $current
     * @param  list<array{id: int, name: string, type: string, amount: float}>  $previousRows
     * @return list<array{name: string, current: float, previous: float, delta: float}>
     */
    private function drivers(array $current, array $previousRows): array
    {
        $previous = [];
        foreach ($this->classify($previousRows)['categories'] as $category) {
            $previous[$category['name']] = ($previous[$category['name']] ?? 0.0) + $category['amount'];
        }

        $currentMap = [];
        foreach ($current as $category) {
            $currentMap[$category['name']] = ($currentMap[$category['name']] ?? 0.0) + $category['amount'];
        }

        $names = array_unique(array_merge(array_keys($currentMap), array_keys($previous)));
        $changes = [];

        foreach ($names as $name) {
            $delta = ($currentMap[$name] ?? 0.0) - ($previous[$name] ?? 0.0);

            if (abs($delta) < 50.0) {
                continue;
            }

            $changes[] = [
                'name' => $name,
                'current' => round($currentMap[$name] ?? 0.0, 2),
                'previous' => round($previous[$name] ?? 0.0, 2),
                'delta' => round($delta, 2),
            ];
        }

        usort($changes, static fn (array $a, array $b): int => abs($b['delta']) <=> abs($a['delta']));

        return array_slice($changes, 0, 3);
    }

    /**
     * @param  list<array{id: int, name: string, amount: float}>  $categories
     * @return array{fixed: float, flexible: float, fixed_share: float, flexible_share: float}
     */
    private function fixedVsFlexible(array $categories, float $consumption): array
    {
        $fixed = 0.0;
        $flexible = 0.0;

        foreach ($categories as $category) {
            $name = Str::ascii(mb_strtolower($category['name']));

            if ($this->matches($name, self::FIXED)) {
                $fixed += (float) $category['amount'];
            } else {
                $flexible += (float) $category['amount'];
            }
        }

        return [
            'fixed' => round($fixed, 2),
            'flexible' => round($flexible, 2),
            'fixed_share' => $consumption > 0.0 ? round($fixed / $consumption * 100, 1) : 0.0,
            'flexible_share' => $consumption > 0.0 ? round($flexible / $consumption * 100, 1) : 0.0,
        ];
    }

    /**
     * Progreso contra las reglas del usuario.
     *
     * @param  array{enough_monthly: float|null, savings_target_pct: int, giving_cap_pct: int, emergency_months: int, emergency_fund_balance: float|null}  $plan
     * @return array<string, mixed>
     */
    private function planProgress(
        array $plan,
        float $income,
        float $consumption,
        float $result,
        ?float $savingsRate,
        float $givingAmount,
        int $months,
    ): array {
        $months = max(1, $months);
        $avgMonthly = $consumption / $months;

        $savingsTarget = (int) $plan['savings_target_pct'];
        $targetNet = $savingsTarget / 100 * $income;

        $givingCap = (int) $plan['giving_cap_pct'];
        $capAmount = $givingCap / 100 * $income;
        $givingShare = $income > 0.0 ? $givingAmount / $income * 100 : 0.0;

        $enough = $plan['enough_monthly'];
        $emergencyMonths = (int) $plan['emergency_months'];
        $balance = $plan['emergency_fund_balance'];
        $emergencyTarget = $emergencyMonths * $avgMonthly;

        return [
            'savings' => [
                'target_pct' => $savingsTarget,
                'actual_pct' => $savingsRate,
                'met' => $savingsRate !== null && $savingsRate >= $savingsTarget,
                'gap_monthly' => round(max(0.0, ($targetNet - $result) / 12), 2),
            ],
            'giving' => [
                'cap_pct' => $givingCap,
                'actual_pct' => round($givingShare, 1),
                'over_amount' => round(max(0.0, $givingAmount - $capAmount), 2),
                'met' => $givingAmount <= $capAmount,
            ],
            'enough' => $enough === null ? null : [
                'enough_monthly' => round((float) $enough, 2),
                'avg_monthly' => round($avgMonthly, 2),
                'over_monthly' => round(max(0.0, $avgMonthly - (float) $enough), 2),
                'met' => $avgMonthly <= (float) $enough,
            ],
            'emergency' => [
                'months_target' => $emergencyMonths,
                'target' => round($emergencyTarget, 2),
                'balance' => $balance === null ? null : round((float) $balance, 2),
                'months_covered' => $balance !== null && $avgMonthly > 0.0 ? round((float) $balance / $avgMonthly, 1) : null,
                'progress_pct' => $balance !== null && $emergencyTarget > 0.0 ? min(100.0, round((float) $balance / $emergencyTarget * 100, 1)) : null,
                'met' => $balance !== null && (float) $balance >= $emergencyTarget,
            ],
        ];
    }

    /**
     * @param  array<int, list<array{id: int, name: string, type: string, amount: float}>>  $categoryTotalsByYear
     * @param  array<int, array{movements: int, months_active: int}>  $activityByYear
     * @return list<array<string, mixed>>
     */
    private function series(array $categoryTotalsByYear, array $activityByYear, int $currentCalendarYear): array
    {
        $years = array_keys($activityByYear);
        sort($years);

        return array_map(function (int $year) use ($categoryTotalsByYear, $activityByYear, $currentCalendarYear): array {
            $classified = $this->classify($categoryTotalsByYear[$year] ?? []);
            $income = $classified['income'];
            $consumption = $classified['consumption'];
            $months = (int) ($activityByYear[$year]['months_active'] ?? 0);

            return [
                'year' => $year,
                'income' => round($income, 2),
                'consumption' => round($consumption, 2),
                'result' => round($income - $consumption, 2),
                'savings_rate' => $income > 0.0 ? $this->pct(($income - $consumption) / $income * 100) : null,
                'movements' => (int) ($activityByYear[$year]['movements'] ?? 0),
                'months_active' => $months,
                'is_current' => $year === $currentCalendarYear,
                'is_partial' => $year === $currentCalendarYear || $months < 12,
            ];
        }, $years);
    }

    /**
     * @param  list<string>  $needles
     */
    private function matches(string $name, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($name, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{id: int, name: string, amount: float}>  $categories
     * @return array<string, float>
     */
    private function buckets(array $categories): array
    {
        $buckets = ['giving' => 0.0, 'family' => 0.0, 'travel' => 0.0, 'food_out' => 0.0, 'savings' => 0.0, 'entertainment' => 0.0];

        foreach ($categories as $category) {
            $name = Str::ascii(mb_strtolower($category['name']));
            $amount = (float) $category['amount'];

            if (str_contains($name, 'regalos y detalles') || str_contains($name, 'donaciones')) {
                $buckets['giving'] += $amount;
            } elseif (str_contains($name, 'viajes')) {
                $buckets['travel'] += $amount;
            } elseif (str_contains($name, 'restaurantes') || str_contains($name, 'delivery')) {
                $buckets['food_out'] += $amount;
            } elseif (str_contains($name, 'ahorro') || str_contains($name, 'fondo de emergencia') || str_contains($name, 'inversiones')) {
                $buckets['savings'] += $amount;
            } elseif (str_contains($name, 'entretenimiento') || str_contains($name, 'suscripciones')) {
                $buckets['entertainment'] += $amount;
            }
        }

        return $buckets;
    }

    private function pct(float $value): float
    {
        $rounded = round($value, 1);

        return $rounded == 0.0 ? 0.0 : $rounded;
    }
}
