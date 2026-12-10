<?php

declare(strict_types=1);

use App\Enums\ReconciliationKind;
use App\Enums\ReconciliationStatus;
use App\Enums\ResolvedBy;
use App\Enums\SourceType;
use App\Models\Detail;
use App\Models\ReconciliationCandidate;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Una fila tal cual la deja el importador de extractos: sin hora real, todo cae
 * a medianoche, con el `Detail` ya resuelto.
 */
function statementDuplicateRow(
    User $user,
    Detail $detail,
    string $amount,
    string $at,
    ?string $message = null,
    string $type = 'expense',
    SourceType $source = SourceType::IMPORT_STATEMENT,
): Transaction {
    return Transaction::create([
        'user_id' => $user->id,
        'detail_id' => $detail->id,
        'amount' => $amount,
        'type_transaction' => $type,
        'date_operation' => $at,
        'message' => $message,
        'source_type' => $source->value,
        'is_manual' => false,
    ]);
}

function statementMerchant(User $user, string $description = 'Yape Yudita Qui'): Detail
{
    return Detail::factory()->create(['user_id' => $user->id, 'description' => $description]);
}

it('informa sin tocar nada mientras no se pase --apply', function () {
    $user = User::factory()->create();
    $detail = statementMerchant($user);

    $primera = statementDuplicateRow($user, $detail, '500.00', '2026-07-22 05:00:00');
    $copias = statementDuplicateRow($user, $detail, '500.00', '2026-07-22 05:00:00');

    $this->artisan('transactions:reconcile-statement-duplicates')
        ->expectsOutputToContain('S/ 500.00')
        ->assertSuccessful();

    expect($primera->fresh()->matched_transaction_id)->toBeNull()
        ->and($copias->fresh()->matched_transaction_id)->toBeNull()
        ->and(ReconciliationCandidate::count())->toBe(0);
});

it('concilia la copia y conserva las dos filas', function () {
    $user = User::factory()->create();
    $detail = statementMerchant($user);

    $primera = statementDuplicateRow($user, $detail, '500.00', '2026-07-22 05:00:00');
    $copias = statementDuplicateRow($user, $detail, '500.00', '2026-07-22 05:00:00');

    $this->artisan('transactions:reconcile-statement-duplicates --apply')->assertSuccessful();

    expect(Transaction::count())->toBe(2)
        ->and($primera->fresh()->matched_transaction_id)->toBeNull()
        ->and($copias->fresh()->matched_transaction_id)->toBe($primera->id);
});

it('colapsa un grupo de tres sobre un solo sobreviviente', function () {
    $user = User::factory()->create();
    $detail = statementMerchant($user);

    $primera = statementDuplicateRow($user, $detail, '500.00', '2026-11-21 05:00:00');
    $segunda = statementDuplicateRow($user, $detail, '500.00', '2026-11-21 05:00:00');
    $tercera = statementDuplicateRow($user, $detail, '500.00', '2026-11-21 05:00:00');

    $this->artisan('transactions:reconcile-statement-duplicates --apply')->assertSuccessful();

    expect($segunda->fresh()->matched_transaction_id)->toBe($primera->id)
        ->and($tercera->fresh()->matched_transaction_id)->toBe($primera->id)
        ->and($primera->fresh()->matched_transaction_id)->toBeNull();
});

it('deja el rastro que permite deshacerlo', function () {
    $user = User::factory()->create();
    $detail = statementMerchant($user);

    statementDuplicateRow($user, $detail, '500.00', '2026-07-22 05:00:00');
    statementDuplicateRow($user, $detail, '500.00', '2026-07-22 05:00:00');

    $this->artisan('transactions:reconcile-statement-duplicates --apply')->assertSuccessful();

    $candidate = ReconciliationCandidate::sole();

    expect($candidate->kind)->toBe(ReconciliationKind::SAME_SOURCE)
        ->and($candidate->status)->toBe(ReconciliationStatus::CONFIRMED)
        ->and($candidate->resolved_by)->toBe(ResolvedBy::SYSTEM);
});

it('no une dos pagos del mismo monto a contrapartes distintas', function () {
    $user = User::factory()->create();

    $a = statementDuplicateRow($user, statementMerchant($user, 'Marcelina Ayq'), '2.00', '2026-09-13 05:00:00');
    $b = statementDuplicateRow($user, statementMerchant($user, 'Nelida Mez*'), '2.00', '2026-09-13 05:00:00');

    $this->artisan('transactions:reconcile-statement-duplicates --apply')->assertSuccessful();

    expect($a->fresh()->matched_transaction_id)->toBeNull()
        ->and($b->fresh()->matched_transaction_id)->toBeNull();
});

it('nunca fusiona un ingreso con un gasto', function () {
    $user = User::factory()->create();
    $detail = statementMerchant($user);

    $gasto = statementDuplicateRow($user, $detail, '100.00', '2026-08-02 05:00:00');
    $ingreso = statementDuplicateRow($user, $detail, '100.00', '2026-08-02 05:00:00', null, 'income');

    $this->artisan('transactions:reconcile-statement-duplicates --apply')->assertSuccessful();

    expect($gasto->fresh()->matched_transaction_id)->toBeNull()
        ->and($ingreso->fresh()->matched_transaction_id)->toBeNull();
});

it('no toca pagos de otro dia ni de otra fuente', function () {
    $user = User::factory()->create();
    $detail = statementMerchant($user);

    $hoy = statementDuplicateRow($user, $detail, '500.00', '2026-07-22 05:00:00');
    $ayer = statementDuplicateRow($user, $detail, '500.00', '2026-07-21 05:00:00');
    $yape = statementDuplicateRow($user, $detail, '500.00', '2026-07-22 05:00:00', null, 'expense', SourceType::IMPORT_APP);

    $this->artisan('transactions:reconcile-statement-duplicates --apply')->assertSuccessful();

    // Solo hay una fila de extracto para ese dia: no hay nada que colapsar.
    expect($hoy->fresh()->matched_transaction_id)->toBeNull()
        ->and($ayer->fresh()->matched_transaction_id)->toBeNull()
        ->and($yape->fresh()->matched_transaction_id)->toBeNull();
});

it('no vuelve a unir lo que el usuario ya separo', function () {
    $user = User::factory()->create();
    $detail = statementMerchant($user);

    $primera = statementDuplicateRow($user, $detail, '500.00', '2026-07-22 05:00:00');
    $repetida = statementDuplicateRow($user, $detail, '500.00', '2026-07-22 05:00:00');

    ReconciliationCandidate::create([
        'user_id' => $user->id,
        'transaction_id' => $primera->id,
        'candidate_transaction_id' => $repetida->id,
        'status' => ReconciliationStatus::REJECTED,
        'resolved_by' => ResolvedBy::USER,
        'resolved_at' => now(),
    ]);

    $this->artisan('transactions:reconcile-statement-duplicates --apply')->assertSuccessful();

    expect($repetida->fresh()->matched_transaction_id)->toBeNull()
        ->and(ReconciliationCandidate::count())->toBe(1);
});

it('es idempotente', function () {
    $user = User::factory()->create();
    $detail = statementMerchant($user);

    statementDuplicateRow($user, $detail, '500.00', '2026-07-22 05:00:00');
    statementDuplicateRow($user, $detail, '500.00', '2026-07-22 05:00:00');

    $this->artisan('transactions:reconcile-statement-duplicates --apply')->assertSuccessful();
    $this->artisan('transactions:reconcile-statement-duplicates --apply')
        ->expectsOutputToContain('No hay duplicados')
        ->assertSuccessful();

    expect(ReconciliationCandidate::count())->toBe(1)
        ->and(Transaction::whereNotNull('matched_transaction_id')->count())->toBe(1);
});
