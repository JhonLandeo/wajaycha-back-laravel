<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Las reglas financieras del usuario: su "suficiente" mensual, la meta de
 * ahorro, el techo de generosidad y el colchón. El recap las usa para mostrar
 * progreso, no para decidir por él.
 */
class FinancialPlan extends Model
{
    protected $table = 'financial_plans';

    protected $fillable = [
        'user_id',
        'enough_monthly',
        'savings_target_pct',
        'giving_cap_pct',
        'emergency_months',
        'emergency_fund_balance',
    ];

    protected function casts(): array
    {
        return [
            'enough_monthly' => 'float',
            'savings_target_pct' => 'int',
            'giving_cap_pct' => 'int',
            'emergency_months' => 'int',
            'emergency_fund_balance' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Las reglas por defecto cuando el usuario todavía no configuró nada.
     *
     * @return array{enough_monthly: float|null, savings_target_pct: int, giving_cap_pct: int, emergency_months: int, emergency_fund_balance: float|null}
     */
    public static function defaults(): array
    {
        return [
            'enough_monthly' => null,
            'savings_target_pct' => 10,
            'giving_cap_pct' => 5,
            'emergency_months' => 3,
            'emergency_fund_balance' => null,
        ];
    }

    /**
     * @return array{enough_monthly: float|null, savings_target_pct: int, giving_cap_pct: int, emergency_months: int, emergency_fund_balance: float|null}
     */
    public function toPlanArray(): array
    {
        return [
            'enough_monthly' => $this->enough_monthly,
            'savings_target_pct' => $this->savings_target_pct,
            'giving_cap_pct' => $this->giving_cap_pct,
            'emergency_months' => $this->emergency_months,
            'emergency_fund_balance' => $this->emergency_fund_balance,
        ];
    }
}
