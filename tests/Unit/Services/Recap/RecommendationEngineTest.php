<?php

declare(strict_types=1);

use App\Services\Recap\RecommendationEngine;

function recommendations(): RecommendationEngine
{
    return new RecommendationEngine();
}

it('recomienda cerrar en positivo cuando el año cerró en déficit', function () {
    $recs = recommendations()->forYear(
        year: 2026,
        totals: ['income' => 50000.0, 'expense' => 56000.0, 'net' => -6000.0, 'savings_rate' => -12.0, 'movements' => 500, 'months_active' => 12],
        previous: null,
        categories: [],
    );

    $deficit = collect($recs)->firstWhere('key', 'deficit');

    expect($deficit)->not->toBeNull()
        ->and($deficit['kind'])->toBe('ajuste')
        ->and($deficit['title'])->toContain('2027')
        ->and($deficit['monthly_impact'])->toBe(500.0);
});

it('nombra la generosidad como fortaleza cuando supera el 8%', function () {
    $recs = recommendations()->forYear(
        year: 2025,
        totals: ['income' => 60000.0, 'expense' => 50000.0, 'net' => 10000.0, 'savings_rate' => 16.7, 'movements' => 900, 'months_active' => 12],
        previous: null,
        categories: [
            ['id' => 38, 'name' => '🎁 Regalos y Detalles (Dados)', 'amount' => 5000.0],
        ],
    );

    $giving = collect($recs)->firstWhere('key', 'giving');

    expect($giving)->not->toBeNull()
        ->and($giving['kind'])->toBe('fortaleza')
        ->and($giving['reason'])->toContain('10%');
});

it('propone subir el ahorro cuando está por debajo del 10%', function () {
    $recs = recommendations()->forYear(
        year: 2025,
        totals: ['income' => 60000.0, 'expense' => 55000.0, 'net' => 5000.0, 'savings_rate' => 8.3, 'movements' => 600, 'months_active' => 12],
        previous: null,
        categories: [],
    );

    $savings = collect($recs)->firstWhere('key', 'savings');

    expect($savings)->not->toBeNull()
        ->and($savings['kind'])->toBe('ajuste')
        ->and($savings['monthly_impact'])->toBe(83.0);
});

it('reconoce la mejora contra el año anterior', function () {
    $recs = recommendations()->forYear(
        year: 2025,
        totals: ['income' => 60000.0, 'expense' => 50000.0, 'net' => 10000.0, 'savings_rate' => 16.7, 'movements' => 900, 'months_active' => 12],
        previous: ['year' => 2024, 'savings_rate_delta' => 5.0],
        categories: [],
    );

    expect(collect($recs)->firstWhere('key', 'progress'))->not->toBeNull();
});

it('no inventa consejo cuando el año está sano', function () {
    $recs = recommendations()->forYear(
        year: 2025,
        totals: ['income' => 60000.0, 'expense' => 50000.0, 'net' => 10000.0, 'savings_rate' => 16.7, 'movements' => 900, 'months_active' => 12],
        previous: ['year' => 2024, 'savings_rate_delta' => 0.0],
        categories: [['id' => 9, 'name' => '🔑 Alquiler / Hipoteca', 'amount' => 20000.0]],
    );

    expect($recs)->toBe([]);
});
