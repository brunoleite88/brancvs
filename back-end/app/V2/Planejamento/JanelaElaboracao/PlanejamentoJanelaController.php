<?php

declare(strict_types=1);

namespace App\V2\Planejamento\JanelaElaboracao;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use App\V2\PlanoEntrega\Comissao\ComissaoAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PlanejamentoJanelaController extends Controller
{
    public function __construct(
        private readonly ComissaoAuthorization $authorization,
        private readonly PlanejamentoJanelaService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirConsultaBasica();

            return response()->json([
                'success' => true,
                'data' => $this->service->listar($request->only(['planejamento_id', 'status', 'somente_abertas'])),
                'permissoes' => $this->authorization->resumoPermissoes($usuario),
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao consultar janelas de elaboração.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function ativasPorPlanejamento(string $planejamentoId): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirConsultaBasica();
            $dados = $this->service->ativasPorPlanejamento($planejamentoId);
            $dados['permissoes'] = $this->authorization->resumoPermissoes($usuario);

            return response()->json([
                'success' => true,
                'data' => $dados,
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao consultar janelas ativas do planejamento.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirGerirJanelas();
            $dados = $request->validate([
                'planejamento_id' => ['required', 'uuid'],
                'titulo' => ['required', 'string', 'max:150'],
                'data_inicio_elaboracao' => ['required', 'date'],
                'data_fim_elaboracao' => ['required', 'date'],
                'data_fim_validacao' => ['nullable', 'date'],
                'prazo_correcao_ressalvas' => ['nullable', 'date'],
                'status' => ['required', Rule::in(['RASCUNHO', 'ABERTA', 'EM_ANALISE', 'ENCERRADA'])],
                'exige_validacao_comissao' => ['nullable', 'boolean'],
                'permite_excecao' => ['nullable', 'boolean'],
                'observacoes' => ['nullable', 'string'],
            ]);

            return response()->json([
                'success' => true,
                'data' => $this->service->salvar($dados, $usuario),
            ], Response::HTTP_CREATED);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $this->statusFromException($e));
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao criar janela de elaboração.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirGerirJanelas();
            $dados = $request->validate([
                'planejamento_id' => ['required', 'uuid'],
                'titulo' => ['required', 'string', 'max:150'],
                'data_inicio_elaboracao' => ['required', 'date'],
                'data_fim_elaboracao' => ['required', 'date'],
                'data_fim_validacao' => ['nullable', 'date'],
                'prazo_correcao_ressalvas' => ['nullable', 'date'],
                'status' => ['required', Rule::in(['RASCUNHO', 'ABERTA', 'EM_ANALISE', 'ENCERRADA'])],
                'exige_validacao_comissao' => ['nullable', 'boolean'],
                'permite_excecao' => ['nullable', 'boolean'],
                'observacoes' => ['nullable', 'string'],
            ]);

            return response()->json([
                'success' => true,
                'data' => $this->service->salvar($dados, $usuario, $id),
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $this->statusFromException($e));
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao atualizar janela de elaboração.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            $this->authorization->exigirGerirJanelas();
            $this->service->excluir($id);

            return response()->json(['success' => true]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $this->statusFromException($e));
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao excluir janela de elaboração.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function statusFromException(IBaseException $e): int
    {
        if (str_starts_with($e->getMessage(), 'Usuário não tem permissão')) {
            return Response::HTTP_FORBIDDEN;
        }

        return $e->getCode() ?: Response::HTTP_UNPROCESSABLE_ENTITY;
    }
}
