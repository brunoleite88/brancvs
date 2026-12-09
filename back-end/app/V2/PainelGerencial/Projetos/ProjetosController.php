<?php

declare(strict_types=1);

namespace App\V2\PainelGerencial\Projetos;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Support\UnidadeVinculoChecker;
use App\V2\PainelGerencial\PainelGerencialService;
use App\V2\PainelGerencial\Validators\PainelRequestValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ProjetosController extends Controller
{
    public function __construct(
        private readonly PainelGerencialService $painelService,
        private readonly ProjetosDataProvider $projetosDataProvider,
        private readonly PainelRequestValidator $validator,
    ) {}

    public function index(): JsonResponse
    {
        try {
            $erroPermissao = $this->autorizarConsultaProjetos();
            if ($erroPermissao !== null) {
                return $erroPermissao;
            }

            $result = $this->projetosDataProvider->getResumo();

            return response()->json(['success' => true, 'data' => $result]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function indicadorPorUnidade(Request $request): JsonResponse
    {
        try {
            $erroPermissao = $this->autorizarConsultaProjetos();
            if ($erroPermissao !== null) {
                return $erroPermissao;
            }

            $filtros = $this->validator->validar($request);
            $result = $this->projetosDataProvider->getIndicadorPorUnidade($filtros);

            return response()->json(['success' => true, 'data' => $result]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function autorizarConsultaProjetos(): ?JsonResponse
    {
        $this->painelService->validarAcesso();

        /** @var Usuario|null $usuario */
        $usuario = Auth::user();
        if (
            $usuario !== null
            && !UnidadeVinculoChecker::pertencePgaae($usuario)
            && !UnidadeVinculoChecker::pertenceComissaoPlanejamento($usuario)
            && !UnidadeVinculoChecker::possuiAlgumaCapacidade($usuario, ['MOD_PROJ', 'MOD_PROJ_CONS'])
        ) {
            return response()->json([
                'error' => 'Permissão insuficiente para consultar Projetos (MOD_PROJ_CONS).',
            ], Response::HTTP_FORBIDDEN);
        }

        return null;
    }
}
