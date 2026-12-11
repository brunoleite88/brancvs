<?php

declare(strict_types=1);

namespace App\V2\PainelGerencial\Conformidade\DataProviders;

use App\Models\Unidade;
use App\Repository\UnidadeRepository;
use App\V2\PainelGerencial\DTOs\DistribuicaoUnidadeDTO;
use App\V2\PainelGerencial\DTOs\FiltrosPainelDTO;
use App\V2\PainelGerencial\DTOs\IndicadorDTO;
use App\V2\PainelGerencial\Traits\ResolveHierarquiaPainel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Regularidade real dos Relatórios Mensais de Atividades (Corregedoria)
 * a partir da tabela `relatorios_corregedoria`.
 */
class RegistroExecucaoPTDataProvider
{
    use ResolveHierarquiaPainel;

    private const SEGMENTOS = [
        'Assinado / Homologado',
        'Em Rascunho',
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
        if (!Schema::connection('tenant')->hasTable('relatorios_corregedoria')) {
            return new DistribuicaoUnidadeDTO($unidade->id, $unidade->sigla, [0, 0], 0);
        }

        $unidadeIds = $this->idsComTodasSubordinadas($unidade);
        $query = DB::connection('tenant')->table('relatorios_corregedoria')
            ->whereNull('deleted_at')
            ->whereIn('unidade_id', $unidadeIds);

        if ($filtros->isHistorico() && $filtros->dataInicio && $filtros->dataFim) {
            $ini = Carbon::parse($filtros->dataInicio);
            $fim = Carbon::parse($filtros->dataFim);
            $iniYm = ($ini->year * 100) + $ini->month;
            $fimYm = ($fim->year * 100) + $fim->month;
            $query->whereRaw('(ano * 100 + mes) BETWEEN ? AND ?', [$iniYm, $fimYm]);
        } else {
            $hoje = now();
            $query->where('ano', $hoje->year)->where('mes', $hoje->month);
        }

        $row = $query->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status IN ('CONCLUIDO_ASSINADO', 'HOMOLOGADO', 'ASSINADO') OR data_assinatura IS NOT NULL THEN 1 ELSE 0 END) as assinados
            ")
            ->first();

        $total = (int) ($row->total ?? 0);
        if ($total === 0) {
            return new DistribuicaoUnidadeDTO($unidade->id, $unidade->sigla, [0, 0], 0);
        }

        $assinados = (int) ($row->assinados ?? 0);
        $rascunhos = max(0, $total - $assinados);

        return new DistribuicaoUnidadeDTO(
            unidadeId: $unidade->id,
            unidadeSigla: $unidade->sigla,
            valores: [$assinados, $rascunhos],
            total: $total,
        );
    }
}
