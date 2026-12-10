<?php

declare(strict_types=1);

use App\Services\Recap\HeadlineEngine;

function headline(): HeadlineEngine
{
    return new HeadlineEngine();
}

it('nombra el año de casa nueva y dice que se comió el ahorro', function () {
    $result = headline()->forYear([
        'year' => 2026,
        'result' => -2404.0,
        'savings_rate' => -4.8,
        'savings_net' => -1686.0,
        'top_driver' => ['name' => '🔑 Alquiler / Hipoteca', 'delta' => 9074.0],
        'top_category' => ['name' => '🔑 Alquiler / Hipoteca', 'share' => 32.0],
        'giving_share' => 8.6,
    ]);

    expect($result['title'])->toBe('Año de casa nueva')
        ->and($result['tone'])->toBe('bad')
        ->and($result['text'])->toContain('alquiler')
        ->and($result['text'])->toContain('ahorro');
});

it('dice año en rojo cuando hay déficit sin tocar el ahorro', function () {
    $result = headline()->forYear([
        'year' => 2025,
        'result' => -500.0,
        'savings_rate' => -1.0,
        'savings_net' => 200.0,
        'top_driver' => null,
        'top_category' => null,
        'giving_share' => 0.0,
    ]);

    expect($result['title'])->toBe('Año en rojo')
        ->and($result['tone'])->toBe('bad');
});

it('reconoce un año de colchón cuando el ahorro supera el 20%', function () {
    $result = headline()->forYear([
        'year' => 2025,
        'result' => 12000.0,
        'savings_rate' => 25.0,
        'savings_net' => 12000.0,
        'top_driver' => null,
        'top_category' => null,
        'giving_share' => 0.0,
    ]);

    expect($result['title'])->toBe('Año de colchón')
        ->and($result['tone'])->toBe('good');
});

it('cae en Robin Hood cuando la generosidad es lo que más resalta', function () {
    $result = headline()->forYear([
        'year' => 2025,
        'result' => 2000.0,
        'savings_rate' => 5.0,
        'savings_net' => 2000.0,
        'top_driver' => null,
        'top_category' => ['name' => '🛒 Supermercado', 'share' => 20.0],
        'giving_share' => 16.0,
    ]);

    expect($result['title'])->toBe('El Robin Hood');
});
