<?php

declare(strict_types=1);

namespace App\Models;

class PilarBsc extends ModelBase
{
    protected $table = 'pilares_bsc';

    protected $with = [];

    public $fillable = [
        'codigo',
        'nome',
        'ordem',
        'cor',
        'descricao',
    ];

    protected $casts = [
        'ordem' => 'integer',
    ];

    public function eixos()
    {
        return $this->hasMany(EixoTematico::class, 'pilar_bsc_id')->orderBy('ordem_bsc')->orderBy('nome');
    }
}
