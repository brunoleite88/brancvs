<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Execucao;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ExecucaoUnidadeController extends Controller
{
    public function __construct(
        private readonly ExecucaoUnidadeAuthorization $authorization,
        private readonly ExecucaoUnidadeService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirConsulta();
            $filtros = $request->only([
                'unidade_id',
                'incluir_subordinadas',
                'filtro_situacao',
                'busca',
                'status_plano',
                'responsavel_id',
            ]);

            return response()->json([
                'success' => true,
                'data' => $this->service->obterPainelExecucao($usuario, $filtros),
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Falha ao carregar painel de execução da unidade.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function registrarCheckin(Request $request): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirConsulta();

            $payload = $request->all();
            if (!isset($payload['itens']) && isset($payload['entrega_id'])) {
                $payload = ['itens' => [$payload]];
            }

            $validated = validator($payload, [
                'itens' => ['required', 'array', 'min:1', 'max:50'],
                'itens.*.entrega_id' => ['required', 'uuid'],
                'itens.*.progresso_realizado' => ['nullable', 'numeric', 'min:0', 'max:100'],
                'itens.*.realizado_valor' => ['nullable'],
                'itens.*.registro_execucao' => ['required', 'string', 'min:3', 'max:4000'],
                'itens.*.processo_sei' => ['nullable', 'string', 'max:60'],
                'itens.*.link_evidencia' => ['nullable', 'string', 'max:500'],
                'itens.*.status_execucao' => ['nullable', Rule::in(ProgressoEntregaHelper::STATUS_EXECUCAO_VALIDOS)],
                'itens.*.checklist' => ['nullable', 'array'],
                'itens.*.data_progresso' => ['nullable', 'date'],
            ])->validate();

            $resultado = $this->service->registrarCheckinLote($usuario, $validated['itens']);

            return response()->json([
                'success' => true,
                'data' => $resultado,
            ], Response::HTTP_CREATED);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->validator->errors()->first()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $this->statusFromException($e));
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Falha ao registrar execução das ações setoriais.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function delegarResponsavel(Request $request, string $entregaId): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirConsulta();
            $validated = $request->validate([
                'responsavel_id' => ['nullable', 'uuid'],
            ]);

            return response()->json([
                'success' => true,
                'data' => $this->service->delegarResponsavel(
                    $usuario,
                    $entregaId,
                    $validated['responsavel_id'] ?? null
                ),
            ]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->validator->errors()->first()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $this->statusFromException($e));
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Falha ao delegar responsável pela ação setorial.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function ajustarPrazo(Request $request, string $entregaId): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirConsulta();
            $validated = $request->validate([
                'prazo_texto' => ['nullable', 'string', 'max:255'],
                'data_fim' => ['nullable', 'date'],
                'justificativa' => ['nullable', 'string', 'max:1000'],
                'processo_sei' => ['nullable', 'string', 'max:60'],
            ]);

            return response()->json([
                'success' => true,
                'data' => $this->service->ajustarPrazo(
                    usuario: $usuario,
                    entregaId: $entregaId,
                    prazoTexto: $validated['prazo_texto'] ?? null,
                    dataFim: $validated['data_fim'] ?? null,
                    justificativa: $validated['justificativa'] ?? null,
                    processoSei: $validated['processo_sei'] ?? null,
                ),
            ]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->validator->errors()->first()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $this->statusFromException($e));
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Falha ao ajustar prazo da ação setorial.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function historico(string $entregaId): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirConsulta();

            return response()->json([
                'success' => true,
                'data' => $this->service->listarHistoricoEntrega($usuario, $entregaId),
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $this->statusFromException($e));
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Falha ao carregar histórico de execução da ação.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function statusFromException(IBaseException $e): int
    {
        $code = (int) $e->getCode();
        if ($code >= 400 && $code < 600) {
            return $code;
        }

        return Response::HTTP_UNPROCESSABLE_ENTITY;
    }
}
