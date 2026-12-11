<?php

declare(strict_types=1);

namespace App\V2\PainelGerencial\AlinhamentoDesempenho\DataProviders;

use App\Enums\StatusEnum;
use App\Models\PlanoEntregaEntrega;
use App\Models\Unidade;
use App\Repository\UnidadeRepository;
use App\V2\PainelGerencial\DTOs\DistribuicaoUnidadeDTO;
use App\V2\PainelGerencial\DTOs\FiltrosPainelDTO;
use App\V2\PainelGerencial\DTOs\IndicadorDTO;
use App\V2\PainelGerencial\Traits\ResolveHierarquiaPainel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Estágio real de execução das ações/entregas nos Planos de Ação Setoriais
 * a partir de `planos_entregas_entregas.progresso_realizado`.
 */
class AvaliacoesPlanoEntregaDataProvider
{
    use ResolveHierarquiaPainel;

    private const SEGMENTOS = [
        'Concluída (100%)',
        'Em andamento (1%–99%)',
        'Não iniciada (0%)',
    ];

    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    protected function getUnidadeRepository(): UnidadeRepository
    {
        return $this->unidadeRepository;
    }

    public function getData(FiltrosPainelDTO $filtros): IndicadorDTO
    {
        $hierarquia = $this->resolverHierarquia($filtros->unidadeId);
        /** @var Unidade $unidade */
        $unidade = $hierarquia['unidade'];
        /** @var Collection<int, Unidade> $filhas */
        $filhas = $hierarquia['filhas'];

        $distribuicoes = [];
        $distribuicoes[] = $this->calcularDistribuicao($unidade, $filtros);

        foreach ($filhas as $filha) {
            $distribuicoes[] = $this->calcularDistribuicao($filha, $filtros);
        }

        return (new IndicadorDTO(
            segmentos: self::SEGMENTOS,
            distribuicoes: $distribuicoes,
        ))->ordenarSubordinadasPorTotal();
    }

    private function calcularDistribuicao(Unidade $unidade, FiltrosPainelDTO $filtros): DistribuicaoUnidadeDTO
    {
        $unidadeIds = $this->idsComTodasSubordinadas($unidade);
        $baseQuery = $this->buildBaseQuery($unidadeIds, $filtros);

        $row = (clone $baseQuery)
            ->selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN COALESCE(progresso_realizado, 0) >= 100 THEN 1 ELSE 0 END) as concluidas,
                SUM(CASE WHEN COALESCE(progresso_realizado, 0) > 0 AND COALESCE(progresso_realizado, 0) < 100 THEN 1 ELSE 0 END) as em_andamento,
                SUM(CASE WHEN COALESCE(progresso_realizado, 0) <= 0 THEN 1 ELSE 0 END) as nao_iniciadas
            ')
            ->first();

        $total = (int) ($row->total ?? 0);
        if ($total === 0) {
            return new DistribuicaoUnidadeDTO($unidade->id, $unidade->sigla, [0, 0, 0], 0);
        }

        return new DistribuicaoUnidadeDTO(
            unidadeId: $unidade->id,
            unidadeSigla: $unidade->sigla,
            valores: [
                (int) ($row->concluidas ?? 0),
                (int) ($row->em_andamento ?? 0),
                (int) ($row->nao_iniciadas ?? 0),
            ],
            total: $total,
        );
    }

    /**
     * @param string[] $unidadeIds
     */
    private function buildBaseQuery(array $unidadeIds, FiltrosPainelDTO $filtros): Builder
    {
        $query = PlanoEntregaEntrega::query()
            ->whereNull('planos_entregas_entregas.deleted_at')
            ->whereHas('planoEntrega', function (Builder $plano) use ($unidadeIds): void {
                $plano->whereIn('unidade_id', $unidadeIds)
                    ->whereNull('deleted_at')
                    ->whereNotIn('status', [StatusEnum::CANCELADO->value, StatusEnum::SUSPENSO->value]);
            });

        if ($filtros->isSituacaoAtual()) {
            $hoje = now()->toDateString();
            $this->aplicarIntersecaoPeriodo($query, $hoje, $hoje);
        }

        if ($filtros->isHistorico() && $filtros->dataInicio && $filtros->dataFim) {
            $this->aplicarIntersecaoPeriodo($query, $filtros->dataInicio, $filtros->dataFim);
        }

        return $query;
    }

    private function aplicarIntersecaoPeriodo(Builder $query, string $inicio, string $fim): void
    {
        $query->whereRaw(
            '(
                (? between DATE(data_inicio) and DATE(COALESCE(data_fim, data_inicio)))
                or (? between DATE(data_inicio) and DATE(COALESCE(data_fim, data_inicio)))
                or (DATE(data_inicio) between ? and ?)
                or (DATE(COALESCE(data_fim, data_inicio)) between ? and ?)
            )',
            [$inicio, $fim, $inicio, $fim, $inicio, $fim]
        );
    }
}
