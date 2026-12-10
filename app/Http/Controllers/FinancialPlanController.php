<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\FinancialPlan\UpdateFinancialPlanRequest;
use App\Models\FinancialPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Las reglas financieras del usuario. Devuelve valores; el recap decide cómo
 * mostrar el progreso.
 */
final class FinancialPlanController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $plan = FinancialPlan::query()
            ->where('user_id', (int) Auth::id())
            ->first();

        return response()->json($plan === null ? FinancialPlan::defaults() : $plan->toPlanArray());
    }

    public function update(UpdateFinancialPlanRequest $request): JsonResponse
    {
        $plan = FinancialPlan::updateOrCreate(
            ['user_id' => (int) Auth::id()],
            $request->validated(),
        );

        return response()->json($plan->toPlanArray());
    }
}
