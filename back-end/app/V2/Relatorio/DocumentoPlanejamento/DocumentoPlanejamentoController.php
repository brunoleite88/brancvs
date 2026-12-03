<?php

declare(strict_types=1);

namespace App\V2\Relatorio\DocumentoPlanejamento;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class DocumentoPlanejamentoController extends Controller
{
    public function __construct(
        private readonly DocumentoPlanejamentoAuthorization $authorization,
        private readonly DocumentoPlanejamentoDataProvider $dataProvider,
        private readonly DocumentoPlanejamentoPdfExporter $pdfExporter,
        private readonly DocumentoPlanejamentoDocxExporter $docxExporter,
    ) {}

    public function planos(): JsonResponse
    {
        try {
            $this->authorization->usuarioAutorizado();
            return response()->json([
                'success' => true,
                'data' => $this->dataProvider->listarPlanosDisponiveis(),
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao listar planejamentos disponíveis.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorization->usuarioAutorizado();
            $params = $this->validarParametros($request);
            $documento = $this->dataProvider->getDocumento($params['planejamento_id'], $params);
            if ($documento === null) {
                return response()->json(['error' => 'Planejamento institucional não encontrado.'], Response::HTTP_NOT_FOUND);
            }
            return response()->json([
                'success' => true,
                'data' => $documento,
            ]);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first() ?? $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao montar o Documento Final do Planejamento.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function exportPdf(Request $request): HttpResponse|JsonResponse
    {
        try {
            $this->authorization->usuarioAutorizado();
            $params = $this->validarParametros($request);
            $documento = $this->dataProvider->getDocumento($params['planejamento_id'], $params);
            if ($documento === null) {
                return response()->json(['error' => 'Planejamento institucional não encontrado.'], Response::HTTP_NOT_FOUND);
            }

            $pdfBytes = $this->pdfExporter->render($documento);
            $slug = Str::slug($documento['plano']['nome']) ?: 'planejamento-estrategico';

            return response($pdfBytes, Response::HTTP_OK, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"documento-final-{$slug}.pdf\"",
            ]);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first() ?? $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao exportar PDF do planejamento.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function exportDocx(Request $request): BinaryFileResponse|JsonResponse
    {
        try {
            $this->authorization->usuarioAutorizado();
            $params = $this->validarParametros($request);
            $documento = $this->dataProvider->getDocumento($params['planejamento_id'], $params);
            if ($documento === null) {
                return response()->json(['error' => 'Planejamento institucional não encontrado.'], Response::HTTP_NOT_FOUND);
            }

            $docxPath = $this->docxExporter->exportToTempFile($documento);
            $slug = Str::slug($documento['plano']['nome']) ?: 'planejamento-estrategico';

            return response()->download(
                $docxPath,
                "documento-final-{$slug}.docx",
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']
            )->deleteFileAfterSend(true);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first() ?? $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao exportar DOCX do planejamento.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function validarParametros(Request $request): array
    {
        $validado = $request->validate([
            'planejamento_id' => ['required', 'uuid'],
            'incluir_swot' => ['nullable'],
            'incluir_pestal' => ['nullable'],
            'incluir_objetivos_metas' => ['nullable'],
            'incluir_planos_acao' => ['nullable'],
            'incluir_projetos_estruturantes' => ['nullable'],
            'incluir_riscos_estrategicos' => ['nullable'],
            'orientacao' => ['nullable', 'in:paisagem,retrato'],
        ]);

        $orientacao = strtolower((string) ($validado['orientacao'] ?? 'paisagem'));
        if (!in_array($orientacao, ['paisagem', 'retrato'], true)) {
            $orientacao = 'paisagem';
        }

        return [
            'planejamento_id' => $validado['planejamento_id'],
            'incluir_swot' => $this->toBool($request->input('incluir_swot'), true),
            'incluir_pestal' => $this->toBool($request->input('incluir_pestal'), true),
            'incluir_objetivos_metas' => $this->toBool($request->input('incluir_objetivos_metas'), true),
            'incluir_planos_acao' => $this->toBool($request->input('incluir_planos_acao'), true),
            'incluir_projetos_estruturantes' => $this->toBool($request->input('incluir_projetos_estruturantes'), true),
            'incluir_riscos_estrategicos' => $this->toBool($request->input('incluir_riscos_estrategicos'), true),
            'orientacao' => $orientacao,
        ];
    }

    private function toBool(mixed $value, bool $default): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
