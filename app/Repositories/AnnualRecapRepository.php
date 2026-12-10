<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Repositories\Contracts\AnnualRecapRepositoryContract;
use Illuminate\Support\Facades\DB;

/**
 * Consultas del recap anual sobre las vistas de lectura.
 *
 * `$userId` es una frontera de autorización, no un filtro de comodidad: sin él
 * estas consultas devolverían los montos de otra persona.
 */
final class AnnualRecapRepository implements AnnualRecapRepositoryContract
{
    public function yearsWithActivity(int $userId): array
    {
        return array_map(
            static fn ($year): int => (int) $year,
            array_keys($this->activityByYear($userId)),
        );
    }

    public function categoryTotalsByYear(int $userId): array
    {
        $timezone = (string) config('app.timezone');

        $rows = DB::table('v_transaction_allocations AS a')
            ->join('categories AS c', 'c.id', '=', 'a.category_id')
            ->where('a.user_id', $userId)
            ->selectRaw('EXTRACT(YEAR FROM (a.date_operation AT TIME ZONE ?))::int AS year', [$timezone])
            ->selectRaw('a.category_id AS id, c.name AS name, a.type_transaction AS type, sum(a.allocated_amount) AS amount')
            ->groupByRaw('1, a.category_id, c.name, a.type_transaction')
            ->orderBy('year')
            ->get();

        $byYear = [];

        foreach ($rows as $row) {
            $byYear[(int) $row->year][] = [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'type' => (string) $row->type,
                'amount' => (float) $row->amount,
            ];
        }

        return $byYear;
    }

    public function activityByYear(int $userId): array
    {
        $timezone = (string) config('app.timezone');

        $rows = DB::table('v_unified_transactions')
            ->where('user_id', $userId)
            ->selectRaw('EXTRACT(YEAR FROM (date_operation AT TIME ZONE ?))::int AS year', [$timezone])
            ->selectRaw('count(*) AS movements')
            ->selectRaw('count(DISTINCT EXTRACT(MONTH FROM (date_operation AT TIME ZONE ?))) AS months_active', [$timezone])
            ->groupByRaw('1')
            ->orderByDesc('year')
            ->get();

        $byYear = [];

        foreach ($rows as $row) {
            $byYear[(int) $row->year] = [
                'movements' => (int) $row->movements,
                'months_active' => (int) $row->months_active,
            ];
        }

        return $byYear;
    }

    public function givingSplit(int $userId): array
    {
        $timezone = (string) config('app.timezone');

        $familyDetailIds = DB::table('transaction_tag AS tt')
            ->join('tags AS tg', 'tg.id', '=', 'tt.tag_id')
            ->join('transactions AS tx', 'tx.id', '=', 'tt.transaction_id')
            ->where('tx.user_id', $userId)
            ->whereRaw('lower(tg.name) in (?, ?)', ['pareja', 'familia'])
            ->distinct()
            ->pluck('tx.detail_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $base = fn () => DB::table('v_transaction_allocations AS a')
            ->join('categories AS c', 'c.id', '=', 'a.category_id')
            ->where('a.user_id', $userId)
            ->where('a.type_transaction', 'expense')
            ->where(function ($query): void {
                $query->where('c.name', 'ilike', '%regalos y detalles%')
                    ->orWhere('c.name', 'ilike', '%donaciones%');
            })
            ->selectRaw('EXTRACT(YEAR FROM (a.date_operation AT TIME ZONE ?))::int AS year', [$timezone])
            ->selectRaw('sum(a.allocated_amount) AS amount')
            ->groupByRaw('1');

        $total = $base()->get()->mapWithKeys(static fn ($row): array => [(int) $row->year => (float) $row->amount])->all();

        $family = [];

        if ($familyDetailIds !== []) {
            $family = $base()
                ->whereIn('a.detail_id', $familyDetailIds)
                ->get()
                ->mapWithKeys(static fn ($row): array => [(int) $row->year => (float) $row->amount])
                ->all();
        }

        $split = [];

        foreach ($total as $year => $amount) {
            $familyAmount = (float) ($family[$year] ?? 0.0);

            $split[$year] = [
                'family' => round($familyAmount, 2),
                'world' => round($amount - $familyAmount, 2),
            ];
        }

        return $split;
    }
}
