<?php

declare(strict_types=1);

namespace App\V2\GestaoRiscos;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class GestaoRiscosController extends Controller
{
    public function __construct(
        private readonly GestaoRiscosAuthorization $authorization,
        private readonly GestaoRiscosDataProvider $dataProvider,
        private readonly GestaoRiscosService $service,
        private readonly GestaoRiscosPdfExporter $pdfExporter,
        private readonly GestaoRiscosDocxExporter $docxExporter,
    ) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirConsultar();
            $filtros = $this->extrairFiltros($request);
            $painel = $this->dataProvider->getPainel($filtros);
            $painel['permissoes'] = $this->authorization->resumoPermissoes($usuario);

            return response()->json([
                'success' => true,
                'data' => $painel,
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao carregar painel de Gestão de Riscos Institucionais.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function entregasCatalogo(Request $request): JsonResponse
    {
        try {
            $this->authorization->exigirConsultar();
            $unidadeId = $request->input('unidade_id');
            $busca = $request->input('busca');

            return response()->json([
                'success' => true,
                'data' => $this->dataProvider->buscarEntregasCatalogo(
                    is_string($unidadeId) && $unidadeId !== '' ? $unidadeId : null,
                    is_string($busca) && $busca !== '' ? $busca : null
                ),
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao consultar entregas setoriais disponíveis.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $this->authorization->exigirConsultar();
            $risco = $this->dataProvider->getRisco($id);
            if ($risco === null) {
                return response()->json(['error' => 'Risco institucional não encontrado.'], Response::HTTP_NOT_FOUND);
            }

            return response()->json([
                'success' => true,
                'data' => $risco,
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao consultar ficha do risco.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirIncluir();
            $dados = $this->validarRisco($request);
            $risco = $this->service->salvarRisco(null, $dados, $usuario);

            return response()->json([
                'success' => true,
                'data' => $risco,
            ], Response::HTTP_CREATED);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first() ?? $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $this->statusAutorizacaoOuUnprocessable($e));
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao cadastrar risco institucional.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirEditar();
            $dados = $this->validarRisco($request);
            $risco = $this->service->salvarRisco($id, $dados, $usuario);

            return response()->json([
                'success' => true,
                'data' => $risco,
            ]);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first() ?? $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $this->statusAutorizacaoOuUnprocessable($e));
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao atualizar risco institucional.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            $this->authorization->exigirExcluir();
            $this->service->excluirRisco($id);

            return response()->json(['success' => true]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao excluir risco institucional.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function registrarRevisao(Request $request, string $id): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirRevisao();
            $validado = $request->validate([
                'relevancia' => ['required', Rule::in(array_column(GestaoRiscosCatalogos::RELEVANCIAS, 'value'))],
                'necessidade_atuacao' => ['required', Rule::in(array_column(GestaoRiscosCatalogos::ATUACOES, 'value'))],
                'probabilidade' => ['nullable', 'integer', 'min:1', 'max:5'],
                'impacto' => ['nullable', 'integer', 'min:1', 'max:5'],
                'nivel_residual' => ['nullable', Rule::in(['BAIXO', 'MEDIO', 'ALTO', 'CRITICO'])],
                'status_risco' => ['nullable', Rule::in(array_column(GestaoRiscosCatalogos::STATUS_RISCO, 'value'))],
                'proxima_revisao_em' => ['nullable', 'date'],
                'parecer_ciclo' => ['nullable', 'string'],
            ]);

            $risco = $this->service->registrarRevisao($id, $validado, $usuario);
            return response()->json(['success' => true, 'data' => $risco]);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first() ?? $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $this->statusAutorizacaoOuUnprocessable($e));
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao registrar revisão do risco.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function atualizarContingencia(Request $request, string $id, string $contingenciaId): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirContingencia();
            $validado = $request->validate([
                'status' => ['required', Rule::in(array_column(GestaoRiscosCatalogos::STATUS_CONTINGENCIA, 'value'))],
                'observacao_acionamento' => ['nullable', 'string'],
            ]);

            $risco = $this->service->atualizarContingenciaStatus($id, $contingenciaId, $validado, $usuario);
            return response()->json(['success' => true, 'data' => $risco]);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first() ?? $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $this->statusAutorizacaoOuUnprocessable($e));
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao atualizar status da contingência.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function registrarIncidente(Request $request, string $id): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirContingencia();
            $validado = $request->validate([
                'data_ocorrencia' => ['required', 'date'],
                'descricao' => ['required', 'string'],
                'impacto_real' => ['nullable', 'string'],
                'contingencia_id' => ['nullable', 'uuid'],
                'origem' => ['nullable', Rule::in(['MANUAL', 'REPACTUACAO', 'ATRASO_ENTREGA'])],
            ]);

            $risco = $this->service->registrarIncidente($id, $validado, $usuario);
            return response()->json(['success' => true, 'data' => $risco]);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first() ?? $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $this->statusAutorizacaoOuUnprocessable($e));
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao registrar incidente do risco.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function converterMedidaEmEntrega(Request $request, string $medidaId): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirEditar();
            $validado = $request->validate([
                'unidade_id' => ['required', 'uuid'],
                'data_inicio' => ['nullable', 'date'],
                'data_fim' => ['nullable', 'date'],
                'descricao_entrega' => ['nullable', 'string'],
            ]);

            $risco = $this->service->converterMedidaEmEntrega($medidaId, $validado, $usuario);
            return response()->json(['success' => true, 'data' => $risco]);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first() ?? $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $this->statusAutorizacaoOuUnprocessable($e));
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao converter providência em ação setorial.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function sincronizarAlertas(): JsonResponse
    {
        try {
            $usuario = $this->authorization->exigirContingencia();
            $resultado = $this->service->sincronizarAlertasDinamicos($usuario);

            return response()->json([
                'success' => true,
                'data' => $resultado,
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao sincronizar alertas dinâmicos de desvios.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function statusAutorizacaoOuUnprocessable(IBaseException $e): int
    {
        if (str_starts_with($e->getMessage(), 'Usuário não tem permissão')) {
            return Response::HTTP_FORBIDDEN;
        }

        return $e->getCode() ?: Response::HTTP_UNPROCESSABLE_ENTITY;
    }

    public function exportPdf(Request $request): HttpResponse|JsonResponse
    {
        try {
            $this->authorization->exigirConsultar();
            $tipoDocumento = $this->resolverTipoDocumento($request);
            $orientacao = $this->resolverOrientacao($request);
            $painel = $this->dataProvider->getPainelParaDocumento($this->extrairFiltros($request));
            $painel['opcoes_documento'] = ['orientacao' => $orientacao];
            $pdfBytes = $this->pdfExporter->render($painel, $tipoDocumento);
            $nomeArquivo = $this->resolverNomeArquivo($tipoDocumento, $painel['escopo_documento']['slug'] ?? 'institucional', 'pdf');

            return response($pdfBytes, Response::HTTP_OK, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"{$nomeArquivo}\"",
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao exportar relatório PDF de riscos.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function exportDocx(Request $request): BinaryFileResponse|JsonResponse
    {
        try {
            $this->authorization->exigirConsultar();
            $tipoDocumento = $this->resolverTipoDocumento($request);
            $orientacao = $this->resolverOrientacao($request);
            $painel = $this->dataProvider->getPainelParaDocumento($this->extrairFiltros($request));
            $painel['opcoes_documento'] = ['orientacao' => $orientacao];
            $docxPath = $this->docxExporter->exportToTempFile($painel, $tipoDocumento);
            $nomeArquivo = $this->resolverNomeArquivo($tipoDocumento, $painel['escopo_documento']['slug'] ?? 'institucional', 'docx');

            return response()->download(
                $docxPath,
                $nomeArquivo,
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']
            )->deleteFileAfterSend(true);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao exportar relatório DOCX de riscos.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function resolverTipoDocumento(Request $request): string
    {
        $tipo = strtoupper(trim((string) $request->input('tipo_documento', 'PLANO_RISCOS')));
        return in_array($tipo, ['PLANO_RISCOS', 'PLANO_CONTINGENCIAS'], true) ? $tipo : 'PLANO_RISCOS';
    }

    private function resolverOrientacao(Request $request): string
    {
        $raw = strtolower(trim((string) $request->input('orientacao', 'paisagem')));
        return in_array($raw, ['paisagem', 'retrato'], true) ? $raw : 'paisagem';
    }

    private function resolverNomeArquivo(string $tipoDocumento, string $slug, string $extensao): string
    {
        $prefixo = $tipoDocumento === 'PLANO_CONTINGENCIAS' ? 'plano-contingencias' : 'plano-gestao-riscos';
        return "{$prefixo}-{$slug}.{$extensao}";
    }

    private function extrairFiltros(Request $request): array
    {
        return array_filter([
            'busca' => $request->input('busca'),
            'relevancia' => $request->input('relevancia'),
            'necessidade_atuacao' => $request->input('necessidade_atuacao'),
            'probabilidade' => $request->input('probabilidade'),
            'impacto' => $request->input('impacto'),
            'nivel_inerente' => $request->input('nivel_inerente'),
            'categoria' => $request->input('categoria'),
            'status' => $request->input('status'),
            'planejamento_id' => $request->input('planejamento_id'),
            'unidade_id' => $request->input('unidade_id'),
            'eixo_tematico_id' => $request->input('eixo_tematico_id'),
            'planejamento_objetivo_id' => $request->input('planejamento_objetivo_id'),
        ], fn($v) => $v !== null && $v !== '');
    }

    private function validarRisco(Request $request): array
    {
        return $request->validate([
            'codigo' => ['nullable', 'string', 'max:20'],
            'titulo' => ['required', 'string', 'max:255'],
            'descricao_evento' => ['required', 'string'],
            'categoria' => ['nullable', Rule::in(array_column(GestaoRiscosCatalogos::CATEGORIAS, 'value'))],
            'origem_diagnostico' => ['nullable', Rule::in(['LIVRE', 'SWOT', 'PESTAL'])],
            'origem_referencia_texto' => ['nullable', 'string'],
            'planejamento_id' => ['nullable', 'uuid'],
            'unidade_gestora_id' => ['nullable', 'uuid'],
            'relevancia' => ['required', Rule::in(array_column(GestaoRiscosCatalogos::RELEVANCIAS, 'value'))],
            'necessidade_atuacao' => ['required', Rule::in(array_column(GestaoRiscosCatalogos::ATUACOES, 'value'))],
            'probabilidade' => ['nullable', 'integer', 'min:1', 'max:5'],
            'impacto' => ['nullable', 'integer', 'min:1', 'max:5'],
            'nivel_residual' => ['nullable', Rule::in(['BAIXO', 'MEDIO', 'ALTO', 'CRITICO'])],
            'status' => ['nullable', Rule::in(array_column(GestaoRiscosCatalogos::STATUS_RISCO, 'value'))],
            'proxima_revisao_em' => ['nullable', 'date'],
            'numero_processo_sei' => ['nullable', 'string', 'max:60'],
            'responsavel_usuario_id' => ['nullable', 'uuid'],
            'fatores' => ['nullable', 'array'],
            'consequencias' => ['nullable', 'array'],
            'medidas_adotadas' => ['nullable', 'array'],
            'providencias_sugeridas' => ['nullable', 'array'],
            'contingencias' => ['nullable', 'array'],
            'unidades' => ['nullable', 'array'],
            'objetivos' => ['nullable', 'array'],
            'entregas' => ['nullable', 'array'],
            'projetos' => ['nullable', 'array'],
            'processos' => ['nullable', 'array'],
        ]);
    }
}
