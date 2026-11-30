<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanoEntregaEntregaValidacao extends ModelBase
{
    protected $table = 'planos_entregas_entregas_validacoes';

    public const PESOS_CRITERIOS = [
        'criterio_alinhamento_estrategico' => 30,
        'criterio_relevancia_meta' => 25,
        'criterio_exequibilidade' => 20,
        'criterio_clareza_indicador' => 15,
        'criterio_abrangencia_transversal' => 10,
    ];

    public $fillable = [
        'plano_entrega_id',
        'plano_entrega_entrega_id',
        'janela_elaboracao_id',
        'avaliador_id',
        'acao',
        'criterio_alinhamento_estrategico',
        'criterio_relevancia_meta',
        'criterio_exequibilidade',
        'criterio_clareza_indicador',
        'criterio_abrangencia_transversal',
        'score_impacto',
        'classificacao_impacto',
        'parecer',
        'ressalvas',
        'resposta_unidade',
    ];

    protected $casts = [
        'criterio_alinhamento_estrategico' => 'integer',
        'criterio_relevancia_meta' => 'integer',
        'criterio_exequibilidade' => 'integer',
        'criterio_clareza_indicador' => 'integer',
        'criterio_abrangencia_transversal' => 'integer',
        'score_impacto' => 'float',
    ];

    /**
     * Calcula score ponderado determinístico (0..100) e classificação de impacto a partir dos 5 critérios (0..5).
     */
    public static function calcularImpacto(array $dados): array
    {
        $somaPonderada = 0.0;
        $pesoTotal = 0.0;

        foreach (self::PESOS_CRITERIOS as $campo => $peso) {
            $valor = max(0, min(5, (int) ($dados[$campo] ?? 0)));
            $somaPonderada += $valor * $peso;
            $pesoTotal += $peso;
        }

        $score = $pesoTotal > 0 ? round(($somaPonderada / ($pesoTotal * 5)) * 100, 2) : 0.0;
        $classificacao = $score >= 75 ? 'ALTO' : ($score >= 50 ? 'MEDIO' : 'BAIXO');

        return [
            'score_impacto' => $score,
            'classificacao_impacto' => $classificacao,
        ];
    }

    public function planoEntrega(): BelongsTo
    {
        return $this->belongsTo(PlanoEntrega::class, 'plano_entrega_id');
    }

    public function entrega(): BelongsTo
    {
        return $this->belongsTo(PlanoEntregaEntrega::class, 'plano_entrega_entrega_id');
    }

    public function janelaElaboracao(): BelongsTo
    {
        return $this->belongsTo(PlanejamentoJanelaElaboracao::class, 'janela_elaboracao_id');
    }

    public function avaliador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'avaliador_id');
    }
}
