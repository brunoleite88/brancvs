<?php

declare(strict_types=1);

namespace App\V2\Home\DataProviders;

use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\Repository\PlanoTrabalhoConsolidacaoRepository;
use App\Repository\PlanoTrabalhoRepository;
use App\Repository\UnidadeRepository;
use App\V2\Corregedoria\CorregedoriaAuthorization;
use App\V2\PlanoEntrega\DataProviders\AvaliacaoPendentePEDataProvider;
use App\V2\PlanoEntrega\DataProviders\HomologacaoPendentePEDataProvider;
use App\V2\PlanoEntrega\DataProviders\RegistroExecucaoAtrasoPEDataProvider;
use App\V2\Home\DTOs\HomeRequestDTO;
use App\V2\Home\Traits\ResolveUnidades;
use App\V2\PlanoTrabalho\DataProviders\AguardandoMinhaAssinaturaDataProvider;
use App\V2\PlanoTrabalho\DataProviders\AguardandoMinhaAvaliacaoDataProvider;
use App\V2\PlanoTrabalho\DataProviders\AguardandoMeuRegistroExecucaoDataProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PendenciasUsuario
{
    use ResolveUnidades;

    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
        private readonly PlanoTrabalhoRepository $planoTrabalhoRepository,
        private readonly PlanoTrabalhoConsolidacaoRepository $consolidacaoRepository,
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly AguardandoMinhaAssinaturaDataProvider $aguardandoAssinatura,
        private readonly AguardandoMinhaAvaliacaoDataProvider $aguardandoAvaliacao,
        private readonly AguardandoMeuRegistroExecucaoDataProvider $aguardandoRegistroExecucao,
        private readonly AvaliacaoPendentePEDataProvider $avaliacaoPendentePE,
        private readonly HomologacaoPendentePEDataProvider $homologacaoPendentePE,
        private readonly RegistroExecucaoAtrasoPEDataProvider $registroExecucaoAtrasoPE,
    ) {}

    protected function getUnidadeRepository(): UnidadeRepository
    {
        return $this->unidadeRepository;
    }

    public function getData(HomeRequestDTO $dto): array
    {
        $escopo = $this->resolverUnidades($dto);
        $subordinadasIds = array_slice($escopo, 1);

        $corregedoria = $this->verificarPendenciasCorregedoria($dto->usuarioId);
        $resumoIndividual = $this->obterResumoIndividual($dto->usuarioId);

        return array_merge([
            'assinaturas_pe_pendentes' => $this->planoEntregaRepository->countPlanosEntregaHomologacao($subordinadasIds),
            'assinaturas_pt_pendentes' => $this->planoTrabalhoRepository->countPlanosTrabalhoAssinatura($escopo, $dto->usuarioId),
            'registros_execucao_pe_atraso' => $this->planoEntregaRepository->countEntregasSemProgresso([$dto->unidadeId], PlanoEntrega::DATA_MUDANCA_REGRA_PE),
            'registros_execucao_pt_atraso' => $this->consolidacaoRepository->countConsolidacoesAtrasadas($dto->usuarioId, [$dto->unidadeId]),
            'avaliacoes_pt_pendentes' => $this->planoTrabalhoRepository->countAguardandoMinhaAvaliacao($escopo, $dto->usuarioId),
            'avaliacoes_pe_pendentes' => $this->planoEntregaRepository->countPlanosEntregaAvaliacao($subordinadasIds, PlanoEntrega::DATA_MUDANCA_REGRA_PE),
            'resumo_individual' => $resumoIndividual,
        ], $corregedoria);
    }

    public function getDataGlobal(string $usuarioId): array
    {
        $unidadesGerenciadas = $this->unidadeRepository->getUnidadesGerenciadas($usuarioId);
        $unidadeIds = $unidadesGerenciadas->pluck('id')->toArray();

        $reAtrasadosProprios = $this->aguardandoRegistroExecucao->count($usuarioId);
        $corregedoria = $this->verificarPendenciasCorregedoria($usuarioId);
        $resumoIndividual = $this->obterResumoIndividual($usuarioId);

        if (empty($unidadeIds)) {
            return array_merge([
                'assinaturas_pe_pendentes' => 0,
                'assinaturas_pt_pendentes' => 0,
                'registros_execucao_pe_atraso' => 0,
                'registros_execucao_pt_atraso' => $reAtrasadosProprios,
                'avaliacoes_pt_pendentes' => 0,
                'avaliacoes_pe_pendentes' => 0,
                'resumo_individual' => $resumoIndividual,
            ], $corregedoria);
        }

        return array_merge([
            'assinaturas_pe_pendentes' => $this->homologacaoPendentePE->count($usuarioId),
            'assinaturas_pt_pendentes' => $this->aguardandoAssinatura->count($usuarioId),
            'registros_execucao_pe_atraso' => $this->registroExecucaoAtrasoPE->count($usuarioId),
            'registros_execucao_pt_atraso' => $reAtrasadosProprios,
            'avaliacoes_pt_pendentes' => $this->aguardandoAvaliacao->count($usuarioId),
            'avaliacoes_pe_pendentes' => $this->avaliacaoPendentePE->count($usuarioId),
            'resumo_individual' => $resumoIndividual,
        ], $corregedoria);
    }

    /**
     * Verifica se o usuário possui acesso de visualização à Corregedoria (CG ou Admin/Desenvolvedor).
     */
    private function possuiAcessoCorregedoria(string $usuarioId): bool
    {
        return app(CorregedoriaAuthorization::class)->podeVisualizarPainelPorId($usuarioId);
    }

    /**
     * Verifica pendências do Relatório Mensal de Atividades e homologações da Corregedoria.
     */
    private function verificarPendenciasCorregedoria(string $usuarioId): array
    {
        $acessoCorregedoria = $this->possuiAcessoCorregedoria($usuarioId);

        if (!Schema::hasTable('relatorios_corregedoria')) {
            return [
                'relatorio_mensal' => null,
                'relatorios_aguardando_homologacao' => 0,
                'acesso_corregedoria' => $acessoCorregedoria,
            ];
        }

        $hoje = now();
        $mes = $hoje->month;
        $ano = $hoje->year;

        $relatorio = DB::table('relatorios_corregedoria')
            ->where('usuario_id', $usuarioId)
            ->where('mes', $mes)
            ->where('ano', $ano)
            ->whereNull('deleted_at')
            ->first();

        $totalAtos = 0;
        if ($relatorio && Schema::hasTable('relatorios_corregedoria_atos')) {
            $totalAtos = DB::table('relatorios_corregedoria_atos')
                ->where('relatorio_corregedoria_id', $relatorio->id)
                ->whereNull('deleted_at')
                ->count();
        }

        $status = $relatorio ? $relatorio->status : 'NAO_INICIADO';
        $pendente = !in_array($status, ['CONCLUIDO_ASSINADO', 'HOMOLOGADO'], true);

        $aguardandoHomologacao = 0;
        if ($acessoCorregedoria) {
            $aguardandoHomologacao = DB::table('relatorios_corregedoria')
                ->where('status', 'CONCLUIDO_ASSINADO')
                ->whereNull('deleted_at')
                ->count();
        }

        return [
            'relatorio_mensal' => [
                'status' => $status,
                'pendente' => $pendente,
                'mes' => $mes,
                'ano' => $ano,
                'relatorio_id' => $relatorio?->id,
                'total_atos' => $totalAtos,
            ],
            'relatorios_aguardando_homologacao' => $aguardandoHomologacao,
            'acesso_corregedoria' => $acessoCorregedoria,
        ];
    }

    /**
     * Retorna resumo do Plano de Ação Individual e da Agenda de Tarefas (Atividades) do usuário.
     */
    private function obterResumoIndividual(string $usuarioId): array
    {
        $planoNumero = null;
        $planoStatus = null;
        $totalEntregasPlano = 0;

        if (Schema::hasTable('planos_trabalhos')) {
            $plano = DB::table('planos_trabalhos')
                ->where('usuario_id', $usuarioId)
                ->whereNull('deleted_at')
                ->orderByRaw("status = 'ATIVO' desc")
                ->orderByDesc('numero')
                ->first(['id', 'numero', 'status']);

            if ($plano) {
                $planoNumero = (int) $plano->numero;
                $planoStatus = (string) $plano->status;
                if (Schema::hasTable('planos_trabalhos_entregas')) {
                    $totalEntregasPlano = DB::table('planos_trabalhos_entregas')
                        ->where('plano_trabalho_id', $plano->id)
                        ->whereNull('deleted_at')
                        ->count();
                }
            }
        }

        $atividadesAndamento = 0;
        $atividadesConcluidas = 0;
        if (Schema::hasTable('atividades')) {
            $atividadesAndamento = DB::table('atividades')
                ->where('usuario_id', $usuarioId)
                ->whereNull('deleted_at')
                ->whereIn('status', ['INICIADO', 'PAUSADO', 'NAO_INICIADO'])
                ->count();

            $atividadesConcluidas = DB::table('atividades')
                ->where('usuario_id', $usuarioId)
                ->whereNull('deleted_at')
                ->where('status', 'CONCLUIDO')
                ->count();
        }

        $acoesDelegadasTotal = 0;
        $acoesDelegadasSemCheckin = 0;
        $acoesDelegadasConcluidas = 0;
        $acoesDelegadasProgressoMedio = 0.0;

        if (
            Schema::hasTable('planos_entregas_entregas')
            && Schema::hasTable('planos_entregas')
            && Schema::hasColumn('planos_entregas_entregas', 'responsavel_id')
        ) {
            $inicioMes = now()->startOfMonth();
            $delegadas = DB::table('planos_entregas_entregas as pee')
                ->join('planos_entregas as pe', 'pe.id', '=', 'pee.plano_entrega_id')
                ->where('pee.responsavel_id', $usuarioId)
                ->whereNull('pee.deleted_at')
                ->whereNull('pe.deleted_at')
                ->whereNull('pe.data_arquivamento')
                ->where('pe.status', 'ATIVO')
                ->get(['pee.progresso_realizado', 'pee.ultimo_progresso_at']);

            $acoesDelegadasTotal = $delegadas->count();
            $somaProg = 0.0;
            foreach ($delegadas as $row) {
                $prog = round((float) ($row->progresso_realizado ?? 0), 1);
                $somaProg += $prog;
                if ($prog >= 100.0) {
                    $acoesDelegadasConcluidas++;
                } elseif (empty($row->ultimo_progresso_at) || \Carbon\Carbon::parse($row->ultimo_progresso_at)->lt($inicioMes)) {
                    $acoesDelegadasSemCheckin++;
                }
            }
            $acoesDelegadasProgressoMedio = $acoesDelegadasTotal > 0
                ? round($somaProg / $acoesDelegadasTotal, 1)
                : 0.0;
        }

        return [
            'plano_numero' => $planoNumero,
            'plano_status' => $planoStatus,
            'total_entregas_plano' => $totalEntregasPlano,
            'atividades_andamento' => $atividadesAndamento,
            'atividades_concluidas' => $atividadesConcluidas,
            'acoes_delegadas_total' => $acoesDelegadasTotal,
            'acoes_delegadas_sem_checkin' => $acoesDelegadasSemCheckin,
            'acoes_delegadas_concluidas' => $acoesDelegadasConcluidas,
            'acoes_delegadas_progresso_medio' => $acoesDelegadasProgressoMedio,
        ];
    }
}
