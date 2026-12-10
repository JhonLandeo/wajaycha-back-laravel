<?php

declare(strict_types=1);

namespace App\Services\Recap;

/**
 * Decide el "estado" del año a partir de proporciones ya calculadas.
 *
 * Igual que el coach (ADR-0009), la etiqueta no la inventa un LLM: se dispara por
 * una regla medible sobre el gasto del usuario, y el texto lleva el número que la
 * justifica. El builder calcula los montos por rubro; acá solo se decide, sin
 * base de datos, para que la regla sea testeable con valores fijos.
 */
final class ArchetypeClassifier
{
    /**
     * Proporción mínima del gasto anual para que el arquetipo califique.
     *
     * Son umbrales de producto, no medidas: cambiarlos reescribe el retrato de
     * todos los años, así que viven en un solo lugar y con nombre.
     */
    private const THRESHOLDS = [
        'giving' => 0.08,
        'family' => 0.04,
        'travel' => 0.10,
        'food_out' => 0.20,
        'savings' => 0.10,
        'entertainment' => 0.10,
    ];

    private const META = [
        'giving' => ['emoji' => '🏹', 'title' => 'El generoso (Robin Hood)'],
        'family' => ['emoji' => '🏡', 'title' => 'El generoso con los suyos'],
        'travel' => ['emoji' => '✈️', 'title' => 'El viajero'],
        'food_out' => ['emoji' => '🍽️', 'title' => 'El gourmet'],
        'savings' => ['emoji' => '🐜', 'title' => 'La hormiga'],
        'entertainment' => ['emoji' => '🎬', 'title' => 'El que disfruta'],
    ];

    /**
     * @param  array<string, float>  $amounts  rubro => gasto del año
     * @param  string|null  $topCategory  nombre de la categoría con más gasto
     * @return list<array{key: string, emoji: string, title: string, reason: string, share: float, amount: float}>
     */
    public function classify(array $amounts, float $totalExpense, ?string $topCategory, int $year): array
    {
        if ($totalExpense <= 0.0) {
            return [];
        }

        $found = [];

        foreach (self::THRESHOLDS as $key => $threshold) {
            $amount = $amounts[$key] ?? 0.0;
            $share = $amount / $totalExpense;

            if ($share < $threshold) {
                continue;
            }

            $found[] = [
                'key' => $key,
                'emoji' => self::META[$key]['emoji'],
                'title' => self::META[$key]['title'],
                'reason' => $this->reason($key, $share, $amount, $year),
                'share' => round($share * 100, 1),
                'amount' => round($amount, 2),
            ];
        }

        if ($found !== []) {
            usort($found, static fn (array $a, array $b): int => $b['share'] <=> $a['share']);

            return $found;
        }

        // Ningún rubro domina: se dice lo que sí es cierto en vez de inventar un
        // personaje. El gasto más grande es el dato honesto que queda.
        return [[
            'key' => 'equilibrado',
            'emoji' => '⚖️',
            'title' => 'El equilibrado',
            'reason' => $topCategory === null
                ? 'Tu gasto se repartió parejo durante '.$year.'.'
                : 'Tu gasto se repartió parejo; lo más fuerte fue '.$topCategory.'.',
            'share' => 0.0,
            'amount' => round($totalExpense, 2),
        ]];
    }

    private function reason(string $key, float $share, float $amount, int $year): string
    {
        $pct = number_format($share * 100, 0, '.', '');
        $money = 'S/ '.number_format($amount, 2, '.', ',');

        return match ($key) {
            'giving' => "El {$pct}% de tu gasto del {$year} ({$money}) se fue en regalos y donaciones al mundo.",
            'family' => "El {$pct}% de tu gasto del {$year} ({$money}) fue para tu pareja o familia.",
            'travel' => "El {$pct}% de tu gasto del {$year} ({$money}) fue en viajes.",
            'food_out' => "El {$pct}% de tu gasto del {$year} ({$money}) fue en salir a comer o pedir delivery.",
            'savings' => "Guardaste el {$pct}% de tu año ({$money}) en ahorro, fondo o inversiones.",
            'entertainment' => "El {$pct}% de tu gasto del {$year} ({$money}) fue en entretenimiento y suscripciones.",
            default => '',
        };
    }
}
