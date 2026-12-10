<?php

declare(strict_types=1);

namespace App\Actions\Recap;

use App\Models\FinancialPlan;
use App\Repositories\Contracts\AnnualRecapRepositoryContract;
use App\Services\Recap\AnnualRecapBuilder;
use Illuminate\Support\Carbon;

/**
 * Conecta la lectura con el builder. No decide: la clasificación (consumo vs
 * ahorro vs deuda vs transferencias), los arquetipos y el plan viven en
 * {@see AnnualRecapBuilder}.
 */
final class BuildAnnualRecapAction
{
    public function __construct(
        private readonly AnnualRecapRepositoryContract $repository,
        private readonly AnnualRecapBuilder $builder,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(int $userId, int $year): array
    {
        $plan = FinancialPlan::query()->where('user_id', $userId)->first();

        return $this->builder->build(
            year: $year,
            categoryTotalsByYear: $this->repository->categoryTotalsByYear($userId),
            activityByYear: $this->repository->activityByYear($userId),
            givingSplit: $this->repository->givingSplit($userId),
            plan: $plan?->toPlanArray() ?? FinancialPlan::defaults(),
            currentCalendarYear: (int) Carbon::now()->year,
        );
    }

    /**
     * @return list<int>
     */
    public function years(int $userId): array
    {
        return $this->repository->yearsWithActivity($userId);
    }
}
