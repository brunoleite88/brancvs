<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanejamentoObjetivoMedicao extends ModelBase
{
    protected $table = 'planejamentos_objetivos_medicoes';

    protected $with = [];

    public $fillable = [
        'planejamento_objetivo_id',
        'usuario_id',
        'data_referencia',
        'valor_apurado',
        'observacao',
        'processo_sei',
        'link_evidencia',
    ];

    protected $casts = [
        'valor_apurado' => 'decimal:2',
        'data_referencia' => 'date:Y-m-d',
    ];

    public function objetivo(): BelongsTo
    {
        return $this->belongsTo(PlanejamentoObjetivo::class, 'planejamento_objetivo_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
