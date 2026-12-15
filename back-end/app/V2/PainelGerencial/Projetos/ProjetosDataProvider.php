<?php

declare(strict_types=1);

namespace App\V2\PainelGerencial\Projetos;

use App\Models\Unidade;
use App\Repository\UnidadeRepository;
use App\V2\PainelGerencial\DTOs\DistribuicaoUnidadeDTO;
use App\V2\PainelGerencial\DTOs\FiltrosPainelDTO;
use App\V2\PainelGerencial\DTOs\IndicadorDTO;
use App\V2\PainelGerencial\Traits\ResolveHierarquiaPainel;
use Illuminate\Support\Facades\DB;

class ProjetosDataProvider
{
    use ResolveHierarquiaPainel;

    private const SEGMENTOS = [
        'Em Execução',
        'Concluído',
        'Planejado',
    ];

    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    protected function getUnidadeRepository(): UnidadeRepository
    {
        return $this->unidadeRepository;
    }

    public function getResumo(): array
    {
        $sgpeProjetos = DB::connection('tenant')->table('sgpe_projetos')
            ->orderBy('codigo')
            ->get();

        $projetosGui = DB::connection('tenant')->table('projetos')
            ->whereNull('deleted_at')
            ->select('id', 'nome', 'progresso', 'status', 'data_inicio', 'data_fim', 'numero_processo_sei')
            ->get()
            ->keyBy(function ($p) {
                if (preg_match('/\[(GT-\d+)\]/i', (string) $p->nome, $m)) {
                    return strtoupper($m[1]);
                }

                return (string) $p->nome;
            });

        $tarefasPorProjeto = DB::connection('tenant')->table('projetos_tarefas')
            ->whereNull('deleted_at')
            ->orderBy('indice')
            ->get()
            ->groupBy('projeto_id');

        $lista = [];
        $emExecucao = 0;
        $concluidos = 0;
        $planejados = 0;
        $totalProgresso = 0.0;
        $totalMarcosGeral = 0;
        $totalMarcosConcluidos = 0;

        foreach ($sgpeProjetos as $sp) {
            $codeUpper = strtoupper((string) $sp->codigo);
            $projetoReal = $projetosGui[$codeUpper] ?? null;

            $guid = $projetoReal?->id ?? null;
            $progresso = $projetoReal ? round((float) $projetoReal->progresso, 1) : 0.0;
            $statusCodigo = $this->normalizarStatusCodigo($projetoReal?->status ?? null, (string) ($sp->status ?? ''));
            $statusLabel = $this->statusLabel($statusCodigo);

            if ($statusCodigo === 'EXECUCAO') {
                $emExecucao++;
            } elseif ($statusCodigo === 'CONCLUIDO') {
                $concluidos++;
            } else {
                $planejados++;
            }

            $totalProgresso += $progresso;

            $tarefas = $guid && isset($tarefasPorProjeto[$guid]) ? $tarefasPorProjeto[$guid] : collect();
            $marcos = [];
            $fonteFinanciamento = null;
            $riscoPrincipal = null;

            foreach ($tarefas as $t) {
                $totalMarcosGeral++;
                if ((float) $t->progresso >= 100 || strtoupper((string) $t->status) === 'CONCLUIDO') {
                    $totalMarcosConcluidos++;
                }

                $tags = json_decode((string) ($t->etiquetas ?? '[]'), true);
                if (is_array($tags)) {
                    foreach ($tags as $tag) {
                        if (($tag['key'] ?? '') === 'fonte' && !empty($tag['value'])) {
                            $fonteFinanciamento = (string) $tag['value'];
                        }
                        if (($tag['key'] ?? '') === 'risco' && !empty($tag['value'])) {
                            $riscoPrincipal = (string) $tag['value'];
                        }
                    }
                }

                $marcos[] = [
                    'id' => $t->id,
                    'nome' => $t->nome,
                    'descricao' => $t->descricao,
                    'data_inicio' => $t->data_inicio ? substr((string) $t->data_inicio, 0, 10) : null,
                    'data_fim' => $t->data_fim ? substr((string) $t->data_fim, 0, 10) : null,
                    'progresso' => round((float) $t->progresso, 1),
                    'status' => $t->status,
                ];
            }

            $seiReal = $projetoReal && !empty(trim((string) $projetoReal->numero_processo_sei))
                ? trim((string) $projetoReal->numero_processo_sei)
                : null;

            $lista[] = [
                'id' => $guid ?? (string) $sp->id,
                'codigo' => $sp->codigo,
                'titulo' => $sp->titulo,
                'tipo' => $sp->tipo,
                'lider' => $sp->lider,
                'unidades_participantes' => $sp->unidades_participantes,
                'status' => $statusLabel,
                'status_codigo' => $statusCodigo,
                'status_sgpe' => $sp->status,
                'prazo' => $sp->prazo,
                'data_inicio' => $projetoReal?->data_inicio ? substr((string) $projetoReal->data_inicio, 0, 10) : null,
                'data_fim' => $projetoReal?->data_fim ? substr((string) $projetoReal->data_fim, 0, 10) : null,
                'objetivo' => $sp->objetivo,
                'krs_vinculados' => $sp->krs_vinculados,
                'progresso' => $progresso,
                'numero_processo_sei' => $seiReal,
                'fonte_financiamento' => $fonteFinanciamento,
                'risco_principal' => $riscoPrincipal,
                'marcos' => $marcos,
            ];
        }

        $total = count($lista);

        return [
            'totais' => [
                'total' => $total,
                'em_execucao' => $emExecucao,
                'concluidos' => $concluidos,
                'planejados' => $planejados,
                'em_implantacao' => $concluidos,
                'em_elaboracao' => $planejados,
                'media_progresso' => $total > 0 ? round($totalProgresso / $total, 1) : 0.0,
                'total_marcos' => $totalMarcosGeral,
                'marcos_concluidos' => $totalMarcosConcluidos,
            ],
            'projetos' => $lista,
        ];
    }

    public function getIndicadorPorUnidade(FiltrosPainelDTO $filtros): IndicadorDTO
    {
        $hierarquia = $this->resolverHierarquia($filtros->unidadeId);
        /** @var Unidade $unidade */
        $unidade = $hierarquia['unidade'];
        $filhas = $hierarquia['filhas'];

        $resumo = $this->getResumo();
        $projetos = $resumo['projetos'];

        $distribuicoes = [];
        $distribuicoes[] = $this->calcularDistribuicaoUnidade($unidade, $projetos);

        foreach ($filhas as $filha) {
            $distribuicoes[] = $this->calcularDistribuicaoUnidade($filha, $projetos);
        }

        return (new IndicadorDTO(
            segmentos: self::SEGMENTOS,
            distribuicoes: $distribuicoes,
        ))->ordenarSubordinadasPorTotal();
    }

    /**
     * @param array<int, array<string, mixed>> $projetos
     */
    private function calcularDistribuicaoUnidade(Unidade $unidade, array $projetos): DistribuicaoUnidadeDTO
    {
        $sigla = strtoupper(trim((string) $unidade->sigla));
        $execucao = 0;
        $concluido = 0;
        $planejado = 0;

        foreach ($projetos as $proj) {
            $lider = strtoupper((string) ($proj['lider'] ?? ''));
            $part = strtoupper((string) ($proj['unidades_participantes'] ?? ''));

            $envolvido = ($sigla === 'PGE-MA') ||
                str_contains($lider, $sigla) ||
                str_contains($part, $sigla);

            if ($envolvido) {
                $codigo = (string) ($proj['status_codigo'] ?? 'PLANEJADO');
                if ($codigo === 'EXECUCAO') {
                    $execucao++;
                } elseif ($codigo === 'CONCLUIDO') {
                    $concluido++;
                } else {
                    $planejado++;
                }
            }
        }

        $valores = [$execucao, $concluido, $planejado];

        return new DistribuicaoUnidadeDTO(
            unidadeId: (string) $unidade->id,
            unidadeSigla: $unidade->sigla,
            valores: $valores,
            total: array_sum($valores),
        );
    }

    private function normalizarStatusCodigo(?string $statusProjeto, string $statusSgpe): string
    {
        $st = strtoupper(trim((string) $statusProjeto));
        if ($st !== '') {
            if (in_array($st, ['INICIADO', 'ATIVO', 'EM_ANDAMENTO'], true)) {
                return 'EXECUCAO';
            }
            if (in_array($st, ['CONCLUIDO', 'FINALIZADO', 'AVALIADO'], true)) {
                return 'CONCLUIDO';
            }

            return 'PLANEJADO';
        }

        if (stripos($statusSgpe, 'Execução') !== false) {
            return 'EXECUCAO';
        }
        if (stripos($statusSgpe, 'Conclu') !== false) {
            return 'CONCLUIDO';
        }

        return 'PLANEJADO';
    }

    private function statusLabel(string $codigo): string
    {
        return match ($codigo) {
            'EXECUCAO' => 'Em Execução',
            'CONCLUIDO' => 'Concluído',
            default => 'Planejado',
        };
    }
}
