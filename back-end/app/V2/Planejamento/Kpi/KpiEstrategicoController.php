<?php

declare(strict_types=1);

namespace App\V2\Planejamento\Kpi;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class KpiEstrategicoController extends Controller
{
    public function __construct(
        private readonly KpiEstrategicoAuthorization $authorization,
        private readonly KpiEstrategicoService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirConsulta();
            $filtros = $request->only(['ano', 'eixo_id', 'unidade_id', 'farol', 'busca', 'status_planos']);

            return response()->json([
                'success' => true,
                'data' => $this->service->obterPainelKpis($usuario, $filtros),
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Falha ao carregar painel de KPIs e KRs estratégicos.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function show(Request $request, string $objetivoId): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirConsulta();
            $filtros = $request->only(['ano']);

            return response()->json([
                'success' => true,
                'data' => $this->service->obterDetalheKr($usuario, $objetivoId, $filtros),
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Falha ao carregar detalhamento do KR.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function atualizarFicha(Request $request, string $objetivoId): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirConsulta();

            $validated = $request->validate([
                'unidade_medida' => ['nullable', 'string', 'max:40'],
                'polaridade' => ['required', Rule::in(KpiCalculoHelper::POLARIDADES)],
                'periodicidade' => ['required', Rule::in(KpiCalculoHelper::PERIODICIDADES)],
                'baseline' => ['nullable', 'numeric'],
                'meta_final' => ['nullable', 'numeric'],
                'ano_meta_final' => ['nullable', 'integer', 'min:2025', 'max:2035'],
                'metas_anuais' => ['nullable', 'array'],
                'formula_calculo' => ['nullable', 'string', 'max:2000'],
                'fonte_verificacao' => ['nullable', 'string', 'max:255'],
            ]);

            return response()->json([
                'success' => true,
                'data' => $this->service->atualizarFichaKpi($usuario, $objetivoId, $validated),
            ]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->validator->errors()->first()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Falha ao atualizar ficha técnica do KPI.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function registrarMedicao(Request $request, string $objetivoId): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirConsulta();

            $validated = $request->validate([
                'data_referencia' => ['required', 'date'],
                'valor_apurado' => ['required', 'numeric'],
                'observacao' => ['nullable', 'string', 'max:2000'],
                'processo_sei' => ['nullable', 'string', 'max:60'],
                'link_evidencia' => ['nullable', 'string', 'max:500'],
            ]);

            return response()->json([
                'success' => true,
                'data' => $this->service->registrarMedicao($usuario, $objetivoId, $validated),
            ], Response::HTTP_CREATED);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->validator->errors()->first()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Falha ao registrar medição do KPI.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function excluirMedicao(string $medicaoId): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirConsulta();

            return response()->json([
                'success' => true,
                'data' => $this->service->excluirMedicao($usuario, $medicaoId),
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Falha ao remover medição do KPI.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function atualizarPesos(Request $request, string $objetivoId): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirConsulta();

            $validated = $request->validate([
                'itens' => ['required', 'array', 'min:1', 'max:200'],
                'itens.*.vinculo_id' => ['required', 'uuid'],
                'itens.*.peso' => ['required', 'numeric', 'min:0.1', 'max:100'],
            ]);

            return response()->json([
                'success' => true,
                'data' => $this->service->atualizarPesosEntregas($usuario, $objetivoId, $validated['itens']),
            ]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->validator->errors()->first()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Falha ao atualizar pesos das ações vinculadas ao KR.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
