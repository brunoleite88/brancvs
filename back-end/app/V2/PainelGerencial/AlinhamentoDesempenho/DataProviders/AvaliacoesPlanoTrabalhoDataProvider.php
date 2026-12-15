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
 * Delegação / responsabilização individual das ações setoriais
 * a partir de `planos_entregas_entregas.responsavel_id`.
 */
class AvaliacoesPlanoTrabalhoDataProvider
{
    use ResolveHierarquiaPainel;

    private const SEGMENTOS = [
        'Com responsável individual',
        'Sob gestão da unidade',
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
                SUM(CASE WHEN responsavel_id IS NOT NULL THEN 1 ELSE 0 END) as delegadas,
                SUM(CASE WHEN responsavel_id IS NULL THEN 1 ELSE 0 END) as unidade_geral
            ')
            ->first();

        $total = (int) ($row->total ?? 0);
        if ($total === 0) {
            return new DistribuicaoUnidadeDTO($unidade->id, $unidade->sigla, [0, 0], 0);
        }

        return new DistribuicaoUnidadeDTO(
            unidadeId: $unidade->id,
            unidadeSigla: $unidade->sigla,
            valores: [
                (int) ($row->delegadas ?? 0),
                (int) ($row->unidade_geral ?? 0),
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
