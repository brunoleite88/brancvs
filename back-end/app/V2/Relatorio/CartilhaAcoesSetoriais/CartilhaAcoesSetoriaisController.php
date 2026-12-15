<?php

declare(strict_types=1);

namespace App\V2\Relatorio\CartilhaAcoesSetoriais;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use App\Repository\UnidadeRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CartilhaAcoesSetoriaisController extends Controller
{
    public function __construct(
        private readonly CartilhaAcoesSetoriaisAuthorization $authorization,
        private readonly CartilhaAcoesSetoriaisDataProvider $dataProvider,
        private readonly CartilhaAcoesSetoriaisPdfExporter $pdfExporter,
        private readonly CartilhaAcoesSetoriaisDocxExporter $docxExporter,
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    public function opcoes(): JsonResponse
    {
        try {
            $usuario = $this->authorization->usuarioAutorizado();
            $escopoTotal = $this->authorization->temEscopoTotal($usuario);
            $permitidas = $this->authorization->unidadesPermitidasIds($usuario, $this->unidadeRepository);

            return response()->json([
                'success' => true,
                'data' => $this->dataProvider->getOpcoes($usuario, $escopoTotal, $permitidas),
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao carregar opções da Cartilha de Ações Setoriais.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $usuario = $this->authorization->usuarioAutorizado();
            $params = $this->validarParametros($request);
            $this->authorization->validarAcessoUnidade($usuario, $params['unidade_id'], $this->unidadeRepository);
            $permitidas = $this->authorization->unidadesPermitidasIds($usuario, $this->unidadeRepository);

            return response()->json([
                'success' => true,
                'data' => $this->dataProvider->getCartilha($params, $permitidas),
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao montar a Cartilha de Ações Setoriais.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function exportPdf(Request $request)
    {
        try {
            $usuario = $this->authorization->usuarioAutorizado();
            $params = $this->validarParametros($request);
            $this->authorization->validarAcessoUnidade($usuario, $params['unidade_id'], $this->unidadeRepository);
            $permitidas = $this->authorization->unidadesPermitidasIds($usuario, $this->unidadeRepository);

            $cartilha = $this->dataProvider->getCartilha($params, $permitidas);
            $pdf = $this->pdfExporter->render($cartilha);
            $slug = $this->nomeArquivoSlug($cartilha);

            return response($pdf, Response::HTTP_OK, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"{$slug}.pdf\"",
            ]);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao exportar a cartilha em PDF.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function exportDocx(Request $request)
    {
        try {
            $usuario = $this->authorization->usuarioAutorizado();
            $params = $this->validarParametros($request);
            $this->authorization->validarAcessoUnidade($usuario, $params['unidade_id'], $this->unidadeRepository);
            $permitidas = $this->authorization->unidadesPermitidasIds($usuario, $this->unidadeRepository);

            $cartilha = $this->dataProvider->getCartilha($params, $permitidas);
            $path = $this->docxExporter->exportToTempFile($cartilha);
            $slug = $this->nomeArquivoSlug($cartilha);

            return response()->download(
                $path,
                "{$slug}.docx",
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']
            )->deleteFileAfterSend(true);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode() ?: Response::HTTP_FORBIDDEN);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Falha ao exportar a cartilha em DOCX.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function nomeArquivoSlug(array $cartilha): string
    {
        $base = (string) ($cartilha['titulo'] ?? 'cartilha-acoes-setoriais');
        $sigla = (string) ($cartilha['unidade_raiz']['sigla'] ?? '');
        if ($sigla !== '') {
            $base .= '-' . $sigla;
        }

        return Str::slug($base) ?: 'cartilha-acoes-setoriais';
    }

    private function validarParametros(Request $request): array
    {
        $validado = $request->validate([
            'unidade_id' => ['nullable', 'uuid'],
            'incluir_unidades_subordinadas' => ['nullable'],
            'somente_vigentes' => ['nullable'],
            'eixo_tematico_id' => ['nullable', 'uuid'],
            'periodoInicio' => ['nullable', 'date'],
            'periodoFim' => ['nullable', 'date'],
            'numero' => ['nullable', 'string', 'max:50'],
            'busca' => ['nullable', 'string', 'max:200'],
            'entregaNome' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', 'string', 'max:50'],
            'orientacao' => ['nullable', 'in:paisagem,retrato'],
        ]);

        $busca = trim((string) ($validado['busca'] ?? $validado['entregaNome'] ?? ''));

        return [
            'unidade_id' => !empty($validado['unidade_id']) ? (string) $validado['unidade_id'] : null,
            'incluir_unidades_subordinadas' => $this->toBool($request->input('incluir_unidades_subordinadas'), false),
            'somente_vigentes' => $this->toBool($request->input('somente_vigentes'), false),
            'eixo_tematico_id' => !empty($validado['eixo_tematico_id']) ? (string) $validado['eixo_tematico_id'] : null,
            'periodoInicio' => !empty($validado['periodoInicio']) ? (string) $validado['periodoInicio'] : null,
            'periodoFim' => !empty($validado['periodoFim']) ? (string) $validado['periodoFim'] : null,
            'numero' => !empty($validado['numero']) ? trim((string) $validado['numero']) : null,
            'busca' => $busca !== '' ? $busca : null,
            'status' => !empty($validado['status']) ? trim((string) $validado['status']) : null,
            'orientacao' => ($validado['orientacao'] ?? 'paisagem') === 'retrato' ? 'retrato' : 'paisagem',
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
