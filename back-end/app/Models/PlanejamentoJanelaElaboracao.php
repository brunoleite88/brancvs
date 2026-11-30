<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlanejamentoJanelaElaboracao extends ModelBase
{
    protected $table = 'planejamentos_janelas_elaboracao';

    public $fillable = [
        'planejamento_id',
        'titulo',
        'data_inicio_elaboracao',
        'data_fim_elaboracao',
        'data_fim_validacao',
        'prazo_correcao_ressalvas',
        'status',
        'exige_validacao_comissao',
        'permite_excecao',
        'observacoes',
        'criado_por_id',
    ];

    protected $casts = [
        'data_inicio_elaboracao' => 'datetime',
        'data_fim_elaboracao' => 'datetime',
        'data_fim_validacao' => 'datetime',
        'prazo_correcao_ressalvas' => 'datetime',
        'exige_validacao_comissao' => 'boolean',
        'permite_excecao' => 'boolean',
    ];

    public function planejamento(): BelongsTo
    {
        return $this->belongsTo(Planejamento::class, 'planejamento_id');
    }

    public function planosEntrega(): HasMany
    {
        return $this->hasMany(PlanoEntrega::class, 'janela_elaboracao_id');
    }

    public function criador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'criado_por_id');
    }

    /**
     * Verifica se a janela está vigente e aberta para criação ou edição inicial de ações.
     */
    public function permiteElaboracaoEm(?Carbon $momento = null): bool
    {
        if ($this->permite_excecao && $this->status !== 'ENCERRADA') {
            return true;
        }
        if ($this->status !== 'ABERTA') {
            return false;
        }
        $ref = $momento ?? now();
        return $ref->betweenIncluded(
            Carbon::parse($this->data_inicio_elaboracao)->startOfDay(),
            Carbon::parse($this->data_fim_elaboracao)->endOfDay()
        );
    }

    /**
     * Verifica se ainda permite correção de entregas devolvidas com ressalvas pela Comissão.
     */
    public function permiteCorrecaoEm(?Carbon $momento = null): bool
    {
        if ($this->permite_excecao && $this->status !== 'ENCERRADA') {
            return true;
        }
        if (!in_array($this->status, ['ABERTA', 'EM_ANALISE'], true)) {
            return false;
        }
        $ref = $momento ?? now();
        $limite = $this->prazo_correcao_ressalvas ?? $this->data_fim_validacao ?? $this->data_fim_elaboracao;
        return $ref->lte(Carbon::parse($limite)->endOfDay());
    }
}
