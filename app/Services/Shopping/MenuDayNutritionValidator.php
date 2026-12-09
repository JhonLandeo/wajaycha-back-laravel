<?php

declare(strict_types=1);

namespace App\Services\Shopping;

use App\DTOs\Shopping\Nutrition;
use App\Models\MealPlanEntry;
use App\Models\MealPlanSettings;

/**
 * Valida la nutrición de un menú día por día contra `daily_calorie_target`.
 *
 * Suma las calorías por persona de todas las comidas de un día (plato y bebida,
 * incluidas las sobras) y compara con el objetivo declarado por el usuario,
 * usando una tolerancia configurable. Un día con datos incompletos no se juzga:
 * se marca `incompleto` para no presentar una medición parcial como exacta
 * (ADR-0031).
 */
final class MenuDayNutritionValidator
{
    public function __construct(
        private readonly NutritionCalculator $nutrition,
    ) {}

    /**
     * @param  iterable<MealPlanEntry>  $entries
     * @return array<int, array{
     *     date: string,
     *     calories_kcal: int|null,
     *     carbs_g: float|null,
     *     protein_g: float|null,
     *     fat_g: float|null,
     *     is_complete: bool,
     *     entries: int,
     *     target_kcal: int|null,
     *     tolerance_pct: int,
     *     deviation_pct: float|null,
     *     status: 'sin_datos'|'incompleto'|'sin_objetivo'|'dentro'|'exceso'|'deficit'
     * }>
     */
    public function summarize(iterable $entries, MealPlanSettings $settings): array
    {
        /** @var array<string, array{nutrition: Nutrition|null, entries: int}> $byDate */
        $byDate = [];

        foreach ($entries as $entry) {
            if ($entry->recipe === null) {
                continue;
            }

            $servings = max(1, (int) $entry->servings);
            $perPerson = $this->nutrition->forEntry($entry)->scale(1.0 / $servings);
            $date = $entry->plan_date->toDateString();

            $byDate[$date] ??= ['nutrition' => null, 'entries' => 0];
            $byDate[$date]['entries']++;
            $byDate[$date]['nutrition'] = $byDate[$date]['nutrition'] === null
                ? $perPerson
                : $byDate[$date]['nutrition']->add($perPerson);
        }

        ksort($byDate);

        $target = $settings->daily_calorie_target;
        $target = $target !== null && $target > 0 ? $target : null;
        $tolerance = (int) config('shopping.day_calorie_tolerance_pct', 10);

        $days = [];

        foreach ($byDate as $date => $row) {
            /** @var Nutrition|null $nutrition */
            $nutrition = $row['nutrition'];
            $status = 'sin_datos';
            $deviation = null;

            if ($nutrition !== null) {
                if (! $nutrition->isComplete()) {
                    $status = 'incompleto';
                } elseif ($target === null) {
                    $status = 'sin_objetivo';
                } else {
                    $deviation = round((($nutrition->kcal - $target) / $target) * 100, 1);

                    if ($deviation > $tolerance) {
                        $status = 'exceso';
                    } elseif ($deviation < -$tolerance) {
                        $status = 'deficit';
                    } else {
                        $status = 'dentro';
                    }
                }
            }

            $days[] = [
                'date' => (string) $date,
                'calories_kcal' => $nutrition === null ? null : (int) round($nutrition->kcal),
                'carbs_g' => $nutrition === null ? null : round($nutrition->carbsG, 1),
                'protein_g' => $nutrition === null ? null : round($nutrition->proteinG, 1),
                'fat_g' => $nutrition === null ? null : round($nutrition->fatG, 1),
                'is_complete' => $nutrition?->isComplete() ?? false,
                'entries' => $row['entries'],
                'target_kcal' => $target,
                'tolerance_pct' => $tolerance,
                'deviation_pct' => $deviation,
                'status' => $status,
            ];
        }

        return $days;
    }
}
