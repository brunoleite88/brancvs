<?php

declare(strict_types=1);

namespace App\V2\Calendario;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use App\Support\AuthenticatedUsuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CalendarioController extends Controller
{
    public function __construct(
        private readonly CalendarioService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $usuario = AuthenticatedUsuario::withAreasDeTrabalho();
            if ($usuario === null) {
                return response()->json(['error' => 'Usuário não autenticado.'], Response::HTTP_UNAUTHORIZED);
            }

            $filtros = $request->only([
                'escopo',
                'unidade_id',
                'incluir_subordinadas',
                'data_inicio',
                'data_fim',
                'tipos',
                'busca',
            ]);

            return response()->json([
                'success' => true,
                'data' => $this->service->obterCalendario($usuario, $filtros),
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Falha ao carregar eventos do calendário.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
