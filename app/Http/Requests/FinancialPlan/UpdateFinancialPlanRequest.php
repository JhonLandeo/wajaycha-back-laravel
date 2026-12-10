<?php

declare(strict_types=1);

namespace App\Http\Requests\FinancialPlan;

use Illuminate\Foundation\Http\FormRequest;

class UpdateFinancialPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'enough_monthly' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'savings_target_pct' => ['required', 'integer', 'min:0', 'max:100'],
            'giving_cap_pct' => ['required', 'integer', 'min:0', 'max:100'],
            'emergency_months' => ['required', 'integer', 'min:0', 'max:24'],
            'emergency_fund_balance' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ];
    }
}
