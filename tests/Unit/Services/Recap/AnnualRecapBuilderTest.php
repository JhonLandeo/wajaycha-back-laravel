<?php

declare(strict_types=1);

use App\Services\Recap\AnnualRecapBuilder;
use App\Services\Recap\ArchetypeClassifier;
use App\Services\Recap\CoachAnalysisBuilder;
use App\Services\Recap\HeadlineEngine;
use App\Services\Recap\RecommendationEngine;

function recapBuilder(): AnnualRecapBuilder
{
    return new AnnualRecapBuilder(new ArchetypeClassifier(), new RecommendationEngine(), new HeadlineEngine(), new CoachAnalysisBuilder());
}

/**
 * @param  array<int, list<array{id: int, name: string, type: string, amount: float}>>  $rows
 * @param  array<int, array{movements: int, months_active: int}>  $activity
 * @return array<string, mixed>
 */
function buildRecap(int $year, array $rows, array $activity): array
{
    return recapBuilder()->build(
        year: $year,
        categoryTotalsByYear: $rows,
        activityByYear: $activity,
        givingSplit: [],
        plan: [
            'enough_monthly' => null,
            'savings_target_pct' => 10,
            'giving_cap_pct' => 5,
            'emergency_months' => 3,
            'emergency_fund_balance' => null,
        ],
        currentCalendarYear: 2025,
    );
}

it('calcula el resultado anual sobre consumo y deja fuera ahorro, deuda y transferencias', function () {
    $recap = buildRecap(2025, [
        2025 => [
            ['id' => 2, 'name' => '💵 Salario', 'type' => 'income', 'amount' => 60000.0],
            ['id' => 9, 'name' => '🔑 Alquiler / Hipoteca', 'type' => 'expense', 'amount' => 20000.0],
            ['id' => 38, 'name' => '🎁 Regalos y Detalles (Dados)', 'type' => 'expense', 'amount' => 5000.0],
            ['id' => 39, 'name' => '🕊️ Donaciones', 'type' => 'expense', 'amount' => 500.0],
            ['id' => 68, 'name' => '🛡️ Ahorro', 'type' => 'expense', 'amount' => 1000.0],
            ['id' => 49, 'name' => '🧾 Pago de Préstamos (Cuotas)', 'type' => 'expense', 'amount' => 500.0],
            ['id' => 58, 'name' => '↔️ Entre Cuentas Propias', 'type' => 'expense', 'amount' => 300.0],
        ],
    ], [2025 => ['movements' => 900, 'months_active' => 12]]);

    expect($recap['totals']['income'])->toBe(60000.0)
        ->and($recap['totals']['consumption'])->toBe(25500.0)
        ->and($recap['totals']['result'])->toBe(34500.0)
        ->and($recap['totals']['savings'])->toBe(1000.0)
        ->and($recap['totals']['debt'])->toBe(500.0)
        ->and($recap['totals']['transfers'])->toBe(300.0)
        ->and($recap['primary']['key'])->toBe('giving');
});

it('marca resultado negativo y lo explica en el diagnóstico', function () {
    $recap = buildRecap(2025, [
        2025 => [
            ['id' => 2, 'name' => '💵 Salario', 'type' => 'income', 'amount' => 50000.0],
            ['id' => 9, 'name' => '🔑 Alquiler / Hipoteca', 'type' => 'expense', 'amount' => 56000.0],
        ],
    ], [2025 => ['movements' => 500, 'months_active' => 12]]);

    expect($recap['totals']['result'])->toBe(-6000.0)
        ->and($recap['headline']['tone'])->toBe('bad')
        ->and($recap['headline']['text'])->toContain('ingresaste');
});

it('arma los drivers comparando el consumo contra el año anterior', function () {
    $recap = buildRecap(2025, [
        2024 => [
            ['id' => 2, 'name' => '💵 Salario', 'type' => 'income', 'amount' => 40000.0],
            ['id' => 9, 'name' => '🔑 Alquiler / Hipoteca', 'type' => 'expense', 'amount' => 8000.0],
        ],
        2025 => [
            ['id' => 2, 'name' => '💵 Salario', 'type' => 'income', 'amount' => 60000.0],
            ['id' => 9, 'name' => '🔑 Alquiler / Hipoteca', 'type' => 'expense', 'amount' => 20000.0],
        ],
    ], [
        2024 => ['movements' => 500, 'months_active' => 12],
        2025 => ['movements' => 900, 'months_active' => 12],
    ]);

    $driver = $recap['drivers'][0];

    expect($driver['name'])->toContain('Alquiler')
        ->and($driver['delta'])->toBe(12000.0)
        ->and($recap['previous']['year'])->toBe(2024);
});

it('separa fijo de flexible en el consumo', function () {
    $recap = buildRecap(2025, [
        2025 => [
            ['id' => 2, 'name' => '💵 Salario', 'type' => 'income', 'amount' => 60000.0],
            ['id' => 9, 'name' => '🔑 Alquiler / Hipoteca', 'type' => 'expense', 'amount' => 20000.0],
            ['id' => 11, 'name' => '📱 Telefonía / Celular', 'type' => 'expense', 'amount' => 600.0],
            ['id' => 33, 'name' => '📺 Suscripciones (Netflix, etc.)', 'type' => 'expense', 'amount' => 2000.0],
            ['id' => 38, 'name' => '🎁 Regalos y Detalles (Dados)', 'type' => 'expense', 'amount' => 3000.0],
        ],
    ], [2025 => ['movements' => 900, 'months_active' => 12]]);

    expect($recap['fixed_vs_flexible']['fixed'])->toBe(20600.0)
        ->and($recap['fixed_vs_flexible']['flexible'])->toBe(5000.0);
});

it('no da arquetipo ni recomendación con historia insuficiente', function () {
    $recap = buildRecap(2025, [
        2025 => [
            ['id' => 38, 'name' => '🎁 Regalos y Detalles (Dados)', 'type' => 'expense', 'amount' => 120.0],
        ],
    ], [2025 => ['movements' => 5, 'months_active' => 1]]);

    expect($recap['has_data'])->toBeTrue()
        ->and($recap['archetypes'])->toBe([])
        ->and($recap['primary'])->toBeNull();
});

it('marca el año en curso como parcial en la serie', function () {
    $recap = buildRecap(2025, [
        2024 => [['id' => 2, 'name' => '💵 Salario', 'type' => 'income', 'amount' => 40000.0]],
        2025 => [['id' => 2, 'name' => '💵 Salario', 'type' => 'income', 'amount' => 60000.0]],
    ], [
        2024 => ['movements' => 500, 'months_active' => 12],
        2025 => ['movements' => 900, 'months_active' => 7],
    ]);

    expect($recap['yearly_comparison'])->toHaveCount(2)
        ->and($recap['yearly_comparison'][0]['is_partial'])->toBeFalse()
        ->and($recap['yearly_comparison'][1]['is_current'])->toBeTrue()
        ->and($recap['yearly_comparison'][1]['is_partial'])->toBeTrue();
});

it('muestra el progreso contra las reglas del plan del usuario', function () {
    $recap = recapBuilder()->build(
        year: 2025,
        categoryTotalsByYear: [
            2025 => [
                ['id' => 2, 'name' => '💵 Salario', 'type' => 'income', 'amount' => 60000.0],
                ['id' => 9, 'name' => '🔑 Alquiler / Hipoteca', 'type' => 'expense', 'amount' => 50000.0],
                ['id' => 38, 'name' => '🎁 Regalos y Detalles (Dados)', 'type' => 'expense', 'amount' => 7000.0],
            ],
        ],
        activityByYear: [2025 => ['movements' => 900, 'months_active' => 12]],
        givingSplit: [],
        plan: [
            'enough_monthly' => 4000.0,
            'savings_target_pct' => 10,
            'giving_cap_pct' => 5,
            'emergency_months' => 3,
            'emergency_fund_balance' => 5000.0,
        ],
        currentCalendarYear: 2025,
    );

    expect($recap['plan_progress']['savings']['met'])->toBeFalse()
        ->and($recap['plan_progress']['savings']['gap_monthly'])->toBe(250.0)
        ->and($recap['plan_progress']['giving']['over_amount'])->toBe(4000.0)
        ->and($recap['plan_progress']['giving']['met'])->toBeFalse()
        ->and($recap['plan_progress']['enough']['over_monthly'])->toBe(750.0)
        ->and($recap['plan_progress']['emergency']['target'])->toBe(14250.0)
        ->and($recap['plan_progress']['emergency']['met'])->toBeFalse();
});

it('genera el análisis del coach con lentes de libros', function () {
    $recap = buildRecap(2025, [
        2024 => [
            ['id' => 2, 'name' => '💵 Salario', 'type' => 'income', 'amount' => 40000.0],
            ['id' => 9, 'name' => '🔑 Alquiler / Hipoteca', 'type' => 'expense', 'amount' => 10000.0],
        ],
        2025 => [
            ['id' => 2, 'name' => '💵 Salario', 'type' => 'income', 'amount' => 60000.0],
            ['id' => 9, 'name' => '🔑 Alquiler / Hipoteca', 'type' => 'expense', 'amount' => 20000.0],
            ['id' => 19, 'name' => '🍜 Restaurantes y Cafés', 'type' => 'expense', 'amount' => 5000.0],
        ],
    ], [
        2024 => ['movements' => 500, 'months_active' => 12],
        2025 => ['movements' => 900, 'months_active' => 12],
    ]);

    $lenses = array_column($recap['analysis'], 'lens');

    expect($lenses)->toContain('Pareto 80/20')
        ->and($lenses)->toContain('The Psychology of Money')
        ->and($lenses)->toContain('Your Money or Your Life');
});

it('distingue regalos a la familia de los regalos al mundo', function () {
    $recap = recapBuilder()->build(
        year: 2025,
        categoryTotalsByYear: [
            2025 => [
                ['id' => 2, 'name' => '💵 Salario', 'type' => 'income', 'amount' => 60000.0],
                ['id' => 9, 'name' => '🔑 Alquiler / Hipoteca', 'type' => 'expense', 'amount' => 30000.0],
                ['id' => 38, 'name' => '🎁 Regalos y Detalles (Dados)', 'type' => 'expense', 'amount' => 5000.0],
            ],
        ],
        activityByYear: [2025 => ['movements' => 900, 'months_active' => 12]],
        givingSplit: [2025 => ['family' => 4500.0, 'world' => 500.0]],
        plan: [
            'enough_monthly' => null,
            'savings_target_pct' => 10,
            'giving_cap_pct' => 5,
            'emergency_months' => 3,
            'emergency_fund_balance' => null,
        ],
        currentCalendarYear: 2025,
    );

    // La mayoría va a la familia: "con los suyos", no Robin Hood.
    expect($recap['primary']['key'])->toBe('family');
});
