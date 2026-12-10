<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();

            $table->decimal('enough_monthly', 10, 2)->nullable()
                ->comment('Consumo mensual que el usuario considera suficiente.');
            $table->unsignedSmallInteger('savings_target_pct')->default(10)
                ->comment('Tasa de ahorro objetivo sobre el ingreso.');
            $table->unsignedSmallInteger('giving_cap_pct')->default(5)
                ->comment('Techo de regalos y donaciones sobre el ingreso.');
            $table->unsignedSmallInteger('emergency_months')->default(3)
                ->comment('Meses de consumo que debe cubrir el colchón.');
            $table->decimal('emergency_fund_balance', 12, 2)->nullable()
                ->comment('Saldo actual del colchón, cargado por el usuario.');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_plans');
    }
};
