<?php

declare(strict_types=1);

namespace App\V2\PainelGerencial\Conformidade\DataProviders;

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
 * Regularidade de check-in mensal nas ações setoriais:
 * compara entregas com check-in registrado em `planos_entregas_entregas_progressos`
 * no período de referência (ou já concluídas 100%) vs. entregas sem check-in.
 */
class RegistroExecucaoPEDataProvider
{
    use ResolveHierarquiaPainel;

    private const SEGMENTOS = [
        'Com check-in / concluída',
        'Sem check-in no período',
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

        $total = (clone $baseQuery)->count();
        if ($total === 0) {
            return new DistribuicaoUnidadeDTO($unidade->id, $unidade->sigla, [0, 0], 0);
        }

        [$inicioCheckin, $fimCheckin] = $this->resolverJanelaCheckin($filtros);

        $comCheckin = (clone $baseQuery)
            ->where(function (Builder $q) use ($inicioCheckin, $fimCheckin): void {
                $q->where('progresso_realizado', '>=', 100)
                    ->orWhereExists(function ($sub) use ($inicioCheckin, $fimCheckin): void {
                        $sub->selectRaw('1')
                            ->from('planos_entregas_entregas_progressos as p')
                            ->whereColumn('p.plano_entrega_entrega_id', 'planos_entregas_entregas.id')
                            ->whereNull('p.deleted_at')
                            ->whereRaw(
                                'DATE(COALESCE(p.data_progresso, p.created_at)) BETWEEN ? AND ?',
                                [$inicioCheckin, $fimCheckin]
                            );
                    });
            })
            ->count();

        $semCheckin = max(0, $total - $comCheckin);

        return new DistribuicaoUnidadeDTO(
            unidadeId: $unidade->id,
            unidadeSigla: $unidade->sigla,
            valores: [$comCheckin, $semCheckin],
            total: $total,
        );
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolverJanelaCheckin(FiltrosPainelDTO $filtros): array
    {
        if ($filtros->isHistorico() && $filtros->dataInicio && $filtros->dataFim) {
            return [$filtros->dataInicio, $filtros->dataFim];
        }

        $hoje = now();

        return [
            $hoje->copy()->startOfMonth()->toDateString(),
            $hoje->copy()->endOfMonth()->toDateString(),
        ];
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
