<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Comissao;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntregaValidacao;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ComissaoPlanoEntregaController extends Controller
{
    public function __construct(
        private readonly ComissaoAuthorization $authorization,
        private readonly ComissaoPlanoEntregaService $service,
    ) {}

    public function fila(Request $request): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirComissaoConsultar();
            $filtros = $request->only([
                'janela_elaboracao_id',
                'planejamento_id',
                'unidade_id',
                'status_validacao',
                'impacto_classificacao',
                'objetivo_id',
                'busca',
            ]);

            return response()->json([
                'success' => true,
                'data' => $this->service->listarFila($filtros, $usuario),
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao carregar fila de validação da Comissão.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function validarEntrega(Request $request, string $entregaId): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirComissaoValidar();
            $dados = $request->validate([
                'decisao' => ['required', Rule::in(['APROVAR', 'DEVOLVER_RESSALVA'])],
                'criterio_alinhamento_estrategico' => ['required', 'integer', 'min:0', 'max:5'],
                'criterio_relevancia_meta' => ['required', 'integer', 'min:0', 'max:5'],
                'criterio_exequibilidade' => ['required', 'integer', 'min:0', 'max:5'],
                'criterio_clareza_indicador' => ['required', 'integer', 'min:0', 'max:5'],
                'criterio_abrangencia_transversal' => ['required', 'integer', 'min:0', 'max:5'],
                'parecer' => ['nullable', 'string'],
                'ressalvas' => ['nullable', 'string'],
            ]);

            return response()->json([
                'success' => true,
                'data' => $this->service->validarEntrega($entregaId, $dados, $usuario),
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao validar entrega pela Comissão de Planejamento.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function submeterPlano(Request $request, string $planoId): JsonResponse
    {
        try {
            $plano = PlanoEntrega::findOrFail($planoId);
            $usuario = $this->authorization->exigirSubmeterUnidade($plano);
            $dados = $request->validate([
                'justificativa' => ['nullable', 'string'],
                'respostas' => ['nullable', 'array'],
                'respostas.*' => ['nullable', 'string'],
            ]);

            return response()->json([
                'success' => true,
                'data' => $this->service->reenviarPlanoAposRessalvas($planoId, $dados, $usuario),
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao submeter/reenviar plano à Comissão.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function historicoEntrega(string $entregaId): JsonResponse
    {
        try {
            $this->authorization->exigirConsultaBasica();
            $historico = PlanoEntregaEntregaValidacao::query()
                ->with('avaliador:id,nome')
                ->where('plano_entrega_entrega_id', $entregaId)
                ->whereNull('deleted_at')
                ->orderByDesc('created_at')
                ->get()
                ->map(fn(PlanoEntregaEntregaValidacao $v) => [
                    'id' => $v->id,
                    'acao' => $v->acao,
                    'avaliador_nome' => $v->avaliador?->nome,
                    'score_impacto' => $v->score_impacto !== null ? (float) $v->score_impacto : null,
                    'classificacao_impacto' => $v->classificacao_impacto,
                    'criterio_alinhamento_estrategico' => $v->criterio_alinhamento_estrategico,
                    'criterio_relevancia_meta' => $v->criterio_relevancia_meta,
                    'criterio_exequibilidade' => $v->criterio_exequibilidade,
                    'criterio_clareza_indicador' => $v->criterio_clareza_indicador,
                    'criterio_abrangencia_transversal' => $v->criterio_abrangencia_transversal,
                    'parecer' => $v->parecer,
                    'ressalvas' => $v->ressalvas,
                    'resposta_unidade' => $v->resposta_unidade,
                    'created_at' => $v->created_at?->toIso8601String(),
                ]);

            return response()->json([
                'success' => true,
                'data' => $historico,
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao carregar histórico de validação da entrega.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
