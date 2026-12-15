<?php

declare(strict_types=1);

namespace App\V2\PainelGerencial\Repactuacao;

use App\Exceptions\Contracts\IBaseException;
use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Support\UnidadeVinculoChecker;
use App\V2\PainelGerencial\PainelGerencialService;
use App\V2\PainelGerencial\Sei\SeiDocumentoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RepactuacaoController extends Controller
{
    public function __construct(
        private readonly PainelGerencialService $painelService,
        private readonly RepactuacaoDataProvider $dataProvider,
        private readonly SeiDocumentoService $seiService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $this->painelService->validarAcesso();

            $ciclo = $request->query('ciclo');
            $status = $request->query('status');
            $unidadeId = $request->query('unidade_id');

            $result = $this->dataProvider->getDadosMonitoramento($ciclo, $status, $unidadeId);

            return response()->json(['success' => true, 'data' => $result]);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Ocorreu um erro ao carregar dados de repactuação.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function entregasPorUnidade(Request $request, string $unidadeId): JsonResponse
    {
        try {
            $this->painelService->validarAcesso();

            $entregas = DB::connection('tenant')->table('planos_entregas_entregas as pee')
                ->join('planos_entregas as pe', 'pe.id', '=', 'pee.plano_entrega_id')
                ->where('pee.unidade_id', $unidadeId)
                ->whereNull('pee.deleted_at')
                ->whereNull('pe.deleted_at')
                ->select([
                    'pee.id',
                    'pee.plano_entrega_id',
                    'pee.descricao_entrega',
                    'pee.meta',
                    'pee.data_inicio',
                    'pee.data_fim',
                    'pee.progresso_realizado',
                    'pe.nome as plano_nome'
                ])
                ->orderBy('pee.descricao_entrega')
                ->get();

            return response()->json(['success' => true, 'data' => $entregas]);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Erro ao buscar entregas da unidade.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $erroPermissao = $this->autorizarAcao(
                'MOD_REPACT_SOLICITAR',
                'Permissão insuficiente para solicitar repactuação (MOD_REPACT_SOLICITAR).'
            );
            if ($erroPermissao !== null) {
                return $erroPermissao;
            }

            $validated = $request->validate([
                'plano_entrega_id' => 'nullable|string',
                'plano_entrega_entrega_id' => 'required|string',
                'unidade_id' => 'required|string',
                'ciclo' => 'required|string',
                'numero_processo_sei' => 'nullable|string|max:100',
                'tipo' => 'required|string|in:PRAZO,META,ESCOPO,OUTRO',
                'motivo' => 'required|string',
                'descricao_ajuste' => 'required|string',
                'justificativa' => 'required|string',
                'data_nova' => 'nullable|date',
                'meta_nova' => 'nullable|string',
            ]);

            $userId = Auth::id() ?? '011fb24b-29d3-45e8-80dd-05357490b9f2';

            $result = $this->dataProvider->criar($validated, $userId);

            return response()->json($result, Response::HTTP_CREATED);
        } catch (ValidationException $e) {
            return response()->json(['error' => $e->validator->errors()->first()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => $e->getMessage()], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function homologar(Request $request, string $id): JsonResponse
    {
        try {
            $erroPermissao = $this->autorizarAcao(
                'MOD_REPACT_DELIBERAR',
                'Permissão insuficiente para deliberar repactuação (MOD_REPACT_DELIBERAR).'
            );
            if ($erroPermissao !== null) {
                return $erroPermissao;
            }

            $parecer = $request->input('parecer');
            $userId = Auth::id() ?? '011fb24b-29d3-45e8-80dd-05357490b9f2';

            $result = $this->dataProvider->homologar($id, $parecer, $userId);

            return response()->json($result);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => $e->getMessage()], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function rejeitar(Request $request, string $id): JsonResponse
    {
        try {
            $erroPermissao = $this->autorizarAcao(
                'MOD_REPACT_DELIBERAR',
                'Permissão insuficiente para deliberar repactuação (MOD_REPACT_DELIBERAR).'
            );
            if ($erroPermissao !== null) {
                return $erroPermissao;
            }

            $request->validate(['parecer' => 'required|string']);
            $parecer = $request->input('parecer');
            $userId = Auth::id() ?? '011fb24b-29d3-45e8-80dd-05357490b9f2';

            $result = $this->dataProvider->rejeitar($id, $parecer, $userId);

            return response()->json($result);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => $e->getMessage()], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function termoSei(Request $request, string $id)
    {
        try {
            $erroPermissao = $this->autorizarAcao(
                'MOD_SEI_EMITIR_DESPACHO',
                'Permissão insuficiente para emitir termos do SEI-MA (MOD_SEI_EMITIR_DESPACHO).'
            );
            if ($erroPermissao !== null) {
                return $erroPermissao;
            }

            $doc = $this->seiService->gerarPdfRepactuacao($id);

            return response($doc['pdf'], Response::HTTP_OK)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'attachment; filename="' . $doc['filename'] . '"');
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => 'Erro ao gerar termo para o SEI-MA: ' . $e->getMessage()], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function vincularSei(Request $request, string $id): JsonResponse
    {
        try {
            $erroPermissao = $this->autorizarAcao(
                'MOD_SEI_VINCULAR',
                'Permissão insuficiente para vincular processo administrativo SEI-MA (MOD_SEI_VINCULAR).'
            );
            if ($erroPermissao !== null) {
                return $erroPermissao;
            }

            $request->validate(['numero_processo_sei' => 'required|string']);
            $numero = $request->input('numero_processo_sei');

            $result = $this->dataProvider->vincularSei($id, $numero);

            return response()->json($result);
        } catch (Throwable $e) {
            report($e);
            return response()->json(['error' => $e->getMessage()], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function autorizarAcao(string $capacidade, string $mensagem): ?JsonResponse
    {
        $this->painelService->validarAcesso();

        /** @var Usuario|null $usuario */
        $usuario = Auth::user();
        $adminPgaae = $usuario !== null
            && (int) $usuario->is_admin === 1
            && UnidadeVinculoChecker::pertencePgaae($usuario);

        if ($usuario !== null && !$usuario->hasPermissionTo($capacidade) && !$adminPgaae) {
            return response()->json(['error' => $mensagem], Response::HTTP_FORBIDDEN);
        }

        return null;
    }
}
