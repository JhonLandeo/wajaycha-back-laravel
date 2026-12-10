<?php

declare(strict_types=1);

namespace App\Services\Recap;

use Illuminate\Support\Str;

/**
 * El "tipo" del año: no un arquetipo fijo de la lista, sino el hecho que más
 * resalta, dicho directo.
 *
 * La prioridad la pone el impacto financiero, no la simpatía: primero el
 * resultado, después el ahorro, y recién ahí el detalle. El título nombra lo que
 * de verdad marcó el año (ej. "Año de casa nueva"), no una etiqueta genérica.
 *
 * Determinista y anclado a los números: cada frase cita la cifra que la dispara.
 */
final class HeadlineEngine
{
    /**
     * @param  array{
     *     year: int,
     *     result: float,
     *     savings_rate: float|null,
     *     savings_net: float,
     *     top_driver: array{name: string, delta: float}|null,
     *     top_category: array{name: string, share: float}|null,
     *     giving_share: float,
     * }  $input
     * @return array{key: string, emoji: string, title: string, text: string, tone: string}
     */
    public function forYear(array $input): array
    {
        $result = (float) $input['result'];
        $rate = $input['savings_rate'];
        $savings = (float) $input['savings_net'];
        $driver = $input['top_driver'];
        $top = $input['top_category'];
        $giving = (float) $input['giving_share'];
        $housing = $driver !== null && $this->mentionsHousing($driver['name']);

        if ($result < 0.0) {
            $deficit = $this->money(abs($result));

            if ($savings < 0.0) {
                return [
                    'key' => 'deficit_savings',
                    'emoji' => $housing ? '🏠' : '🚨',
                    'title' => $housing ? 'Año de casa nueva' : 'Te comiste el ahorro',
                    'text' => $housing
                        ? "El alquiler se comió el año: gastaste {$deficit} más de lo que ingresaste y tiraste {$this->money(abs($savings))} del ahorro."
                        : "Gastaste {$deficit} más de lo que ingresaste y tiraste {$this->money(abs($savings))} del ahorro.",
                    'tone' => 'bad',
                ];
            }

            return [
                'key' => 'deficit',
                'emoji' => $housing ? '🏠' : '🔴',
                'title' => $housing ? 'Año de casa nueva' : 'Año en rojo',
                'text' => "Gastaste {$deficit} más de lo que ingresaste.",
                'tone' => 'bad',
            ];
        }

        if ($rate !== null && $rate >= 20.0) {
            return [
                'key' => 'saver',
                'emoji' => '💪',
                'title' => 'Año de colchón',
                'text' => 'Guardaste '.$this->number($rate).'% de tu ingreso ('.$this->money($result).').',
                'tone' => 'good',
            ];
        }

        if ($giving >= 15.0) {
            return [
                'key' => 'giving',
                'emoji' => '🏹',
                'title' => 'El Robin Hood',
                'text' => 'El '.$this->number($giving).'% de tu consumo fue en regalos y donaciones.',
                'tone' => 'good',
            ];
        }

        if ($top !== null && $top['share'] >= 30.0) {
            return [
                'key' => 'category',
                'emoji' => '🎯',
                'title' => 'El año del '.mb_strtolower($top['name']),
                'text' => $top['name'].' se llevó '.$this->number($top['share']).'% de tu consumo.',
                'tone' => 'neutral',
            ];
        }

        return [
            'key' => 'balanced',
            'emoji' => '⚖️',
            'title' => 'Año equilibrado',
            'text' => 'Te quedó '.$this->money($result).($rate !== null ? ' ('.$this->number($rate).'%)' : '').'.',
            'tone' => 'neutral',
        ];
    }

    private function mentionsHousing(string $name): bool
    {
        $name = Str::ascii(mb_strtolower($name));

        return str_contains($name, 'alquiler') || str_contains($name, 'hipoteca');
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
