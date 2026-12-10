<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Recap\BuildAnnualRecapAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * El "Wrapped" anual. Delgado: lee el año pedido y devuelve el retrato que arma
 * la acción. `index` entrega los años disponibles y el último recap para que la
 * pantalla abra sin un round-trip extra.
 */
final class RecapController extends Controller
{
    public function __construct(private readonly BuildAnnualRecapAction $action) {}

    public function index(Request $request): JsonResponse
    {
        $userId = (int) Auth::id();
        $years = $this->action->years($userId);

        return response()->json([
            'years' => $years,
            'recap' => $years === [] ? null : $this->action->execute($userId, $years[0]),
        ]);
    }

    public function show(Request $request, int $year): JsonResponse
    {
        abort_unless($year >= 2000 && $year <= 2200, 404);

        return response()->json(
            $this->action->execute((int) Auth::id(), $year)
        );
    }
}
