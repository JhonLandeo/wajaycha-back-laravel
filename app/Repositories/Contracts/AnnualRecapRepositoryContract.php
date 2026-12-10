<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

/**
 * Lecturas del recap anual. Devuelve montos por categoría y año; la clasificación
 * (consumo vs ahorro vs deuda vs transferencias) y todo el juicio viven en el
 * builder, que no toca la base.
 *
 * Todos los cálculos leen las vistas unificadas: un movimiento conciliado cuenta
 * una vez y uno repartido aporta a cada categoría solo su parte.
 */
interface AnnualRecapRepositoryContract
{
    /**
     * Años con movimientos, del más reciente al más viejo.
     *
     * @return list<int>
     */
    public function yearsWithActivity(int $userId): array;

    /**
     * Montos por categoría y tipo, agrupados por año.
     *
     * Se agrupa por nombre de categoría (no por id) para que el builder clasifique
     * igual para todos los usuarios: los ids del árbol son suyos, los nombres no.
     *
     * @return array<int, list<array{id: int, name: string, type: string, amount: float}>>
     */
    public function categoryTotalsByYear(int $userId): array;

    /**
     * Movimientos y meses con actividad por año.
     *
     * @return array<int, array{movements: int, months_active: int}>
     */
    public function activityByYear(int $userId): array;

    /**
     * Regalos y donaciones por año, separando lo que va a la pareja/familia (por
     * etiqueta) de lo que va al mundo. Es lo que distingue "generoso con los
     * tuyos" de un Robin Hood.
     *
     * @return array<int, array{family: float, world: float}>
     */
    public function givingSplit(int $userId): array;
}
