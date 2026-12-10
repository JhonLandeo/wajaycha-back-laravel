<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\ReconciliationKind;
use App\Enums\ReconciliationStatus;
use App\Enums\ResolvedBy;
use App\Enums\SourceType;
use App\Models\ReconciliationCandidate;
use App\Models\Transaction;
use App\Services\Reconciliation\ReconciliationLinker;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Colapsa las copias de un mismo movimiento dentro de UN MISMO extracto.
 *
 * El detector de duplicados cruza puertas distintas a proposito: dos filas de la
 * misma fuente que se repiten son un problema de esa fuente, y el importador de
 * Yape ya las cubre en `transactions:reconcile-import-duplicates`. Pero el
 * importador de extractos no tenia ese pase, y reimportar un periodo dejaba en
 * pie varias filas identicas del banco —el alquiler de S/ 500 del mismo dia
 * grabado dos o tres veces— que ninguna de las dos rutas miraba.
 *
 * La regla es la mas estrecha que describe el dano: mismo usuario, mismo
 * `Detail`, mismo monto, mismo sentido, mismo mensaje y el MISMO DIA, dentro de
 * `import_statement`. El extracto del BCP no trae hora —toda fila cae a
 * medianoche— asi que dos copias del mismo pago son indistinguibles de un mismo
 * dia; es el mismo hecho que `DuplicateCandidateDetector::structuralDuplicateOf()`
 * ya trata como estructural, no como sospecha.
 *
 * No inventa nada nuevo. Nada se borra: la copia conserva su fila y deja de
 * contar via `matched_transaction_id`; el par se escribe como `same_source`
 * confirmado por el sistema, asi que aparece en la lista de "unificados
 * automaticamente" y se deshace de a uno.
 *
 * Una pareja que el usuario ya separo no se vuelve a unir: su decision gana.
 */
class ReconcileStatementDuplicates extends Command
{
    protected $signature = 'transactions:reconcile-statement-duplicates
        {--apply : Escribe los cambios en vez de solo informarlos}
        {--user= : Limita la corrida a un solo usuario}';

    protected $description = 'Colapsa los movimientos repetidos de un mismo extracto que ninguna otra ruta miraba';

    public function __construct(private readonly ReconciliationLinker $linker)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');

        $this->info($apply
            ? 'Aplicando: los enlaces se escriben.'
            : 'Simulación: nada de esto se escribe.');

        $groups = $this->duplicateGroups($this->statementRows());

        if ($groups === []) {
            $this->info('No hay duplicados de extracto pendientes de conciliar.');

            return self::SUCCESS;
        }

        $this->report($groups);

        if (! $apply) {
            $this->warn('Simulación: no se escribió nada. Vuelve a correrlo con --apply para escribir los cambios.');

            return self::SUCCESS;
        }

        $merged = 0;

        foreach ($groups as $group) {
            $merged += $this->reconcile($group);
        }

        $this->info("Total: {$merged} fila(s) dejaron de contar.");
        $this->line('Revisables y reversibles desde /reconciliation-candidates/auto-merged.');

        return self::SUCCESS;
    }

    /**
     * Las filas de extracto que todavia cuentan.
     *
     * @return Collection<int, Transaction>
     */
    private function statementRows(): Collection
    {
        return Transaction::query()
            ->select(['id', 'user_id', 'detail_id', 'amount', 'type_transaction', 'message', 'date_operation', 'category_id'])
            ->where('source_type', SourceType::IMPORT_STATEMENT->value)
            ->whereNull('matched_transaction_id')
            ->when($this->option('user'), fn ($query, $userId) => $query->where('user_id', (int) $userId))
            ->orderBy('id')
            ->get();
    }

    /**
     * Agrupa las filas que son el mismo movimiento por construccion.
     *
     * La clave exige el MISMO `Detail`: dos pagos al mismo monto y el mismo dia
     * pero a contrapartes distintas son movimientos distintos, y el detector
     * cruzado ya los deja pasar porque no comparten puerta.
     *
     * @param  Collection<int, Transaction>  $rows
     * @return list<array{user_id: int, master: int, satellites: int[], amount: float, type: string, date: string, category: int|null}>
     */
    private function duplicateGroups(Collection $rows): array
    {
        $groups = [];

        foreach ($rows->groupBy(fn (Transaction $t): string => $this->movementKey($t)) as $sameMovement) {
            /** @var Transaction $master */
            $master = $sameMovement->first();

            $satellites = [];

            foreach ($sameMovement as $row) {
                if ((int) $row->id === (int) $master->id) {
                    continue;
                }

                if ($this->userSeparated((int) $master->id, (int) $row->id)) {
                    continue;
                }

                $satellites[] = (int) $row->id;
            }

            if ($satellites === []) {
                continue;
            }

            $groups[] = [
                'user_id' => (int) $master->user_id,
                'master' => (int) $master->id,
                'satellites' => $satellites,
                'amount' => (float) $master->amount,
                'type' => (string) $master->type_transaction,
                'date' => Carbon::parse($master->date_operation)->toDateString(),
                'category' => $master->category_id === null ? null : (int) $master->category_id,
            ];
        }

        return $groups;
    }

    /**
     * La identidad de un movimiento dentro de un extracto.
     *
     * El dia se recorta en la zona horaria de la aplicacion: el importador de PDF
     * escribe la fecha sin hora, y esa medianoche es medianoche de Lima.
     */
    private function movementKey(Transaction $t): string
    {
        return implode('|', [
            $t->user_id,
            $t->detail_id,
            $t->amount,
            $t->type_transaction,
            $t->message ?? '',
            Carbon::parse($t->date_operation)->timezone(config('app.timezone'))->toDateString(),
        ]);
    }

    /**
     * Un par que el usuario ya separo no se vuelve a unir: su decision gana.
     */
    private function userSeparated(int $a, int $b): bool
    {
        return ReconciliationCandidate::query()
            ->where('status', ReconciliationStatus::REJECTED)
            ->where(fn ($pair) => $pair
                ->where(fn ($q) => $q->where('transaction_id', $a)->where('candidate_transaction_id', $b))
                ->orWhere(fn ($q) => $q->where('transaction_id', $b)->where('candidate_transaction_id', $a)))
            ->exists();
    }

    /**
     * @param  array{user_id: int, master: int, satellites: int[], amount: float, type: string, date: string, category: int|null}  $group
     */
    private function reconcile(array $group): int
    {
        return DB::transaction(function () use ($group): int {
            $master = Transaction::query()->find($group['master']);

            if ($master === null) {
                return 0;
            }

            $done = 0;

            foreach ($group['satellites'] as $satelliteId) {
                $satellite = Transaction::query()->find($satelliteId);

                if ($satellite === null) {
                    continue;
                }

                try {
                    // Savepoint propio: en PostgreSQL una violacion de unicidad sin
                    // savepoint aborta la transaccion entera, y el indice de pares
                    // rechazados por el usuario es un arbitro que puede rechazar.
                    DB::transaction(fn () => ReconciliationCandidate::create([
                        'user_id' => $group['user_id'],
                        'transaction_id' => $group['master'],
                        'candidate_transaction_id' => $satelliteId,
                        'kind' => ReconciliationKind::SAME_SOURCE,
                        'master_transaction_id' => $group['master'],
                        'status' => ReconciliationStatus::CONFIRMED,
                        'resolved_by' => ResolvedBy::SYSTEM,
                        'resolved_at' => now(),
                    ]));
                } catch (UniqueConstraintViolationException) {
                    continue;
                }

                $satellite->update(['matched_transaction_id' => $master->id]);
                $this->linker->inheritCategory($master, $satellite);

                $done++;
            }

            return $done;
        });
    }

    /**
     * @param  list<array{user_id: int, master: int, satellites: int[], amount: float, type: string, date: string, category: int|null}>  $groups
     */
    private function report(array $groups): void
    {
        $rows = [];

        foreach ($groups as $group) {
            $rows[] = [
                (string) $group['master'],
                implode(', ', array_map(static fn (int $id): string => (string) $id, $group['satellites'])),
                $group['type'] === 'income' ? 'Ingreso' : 'Gasto',
                'S/ '.number_format($group['amount'], 2),
                $group['date'],
                count($group['satellites']),
            ];
        }

        $extra = array_sum(array_map(fn (array $group): int => count($group['satellites']), $groups));
        $amount = array_sum(array_map(
            fn (array $group): float => $group['amount'] * count($group['satellites']),
            $groups,
        ));

        $this->info(sprintf('%d grupo(s), %d fila(s) de más, S/ %s contando doble.',
            count($groups), $extra, number_format($amount, 2)));

        $this->table(['Sobrevive', 'Absorbe', 'Tipo', 'Monto', 'Fecha', 'Copias'], $rows);
    }
}
