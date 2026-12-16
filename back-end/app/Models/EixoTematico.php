<?php

namespace App\Models;

use App\Models\ModelBase;
use App\Models\PlanejamentoObjetivo;

class EixoTematico extends ModelBase
{
  protected $table = 'eixos_tematicos';

  protected $with = [];

  public $fillable = [ /* TYPE; NULL?; DEFAULT?; */ // COMMENT
    'nome', /* varchar(256); NOT NULL; */ // Nome do eixo temático
    'icone', /* varchar(100); NOT NULL; */ // Classe CSS do icone relacionado ao eixo temático
    'cor', /* varchar(100); NOT NULL; */ // Código HEX da cor relacionada ao eixo temático
    'descricao', /* text; */
    'pilar_bsc_id', /* char(36); */ // Pilar / Perspectiva do Balanced Scorecard (BSC)
    'ordem_bsc', /* smallint unsigned; */ // Ordem do eixo dentro do pilar BSC no Mapa Estratégico
    //'deleted_at', /* timestamp; */
  ];

  protected $casts = [
    'ordem_bsc' => 'integer',
  ];

  //Belongs
  public function pilarBsc()
  {
    return $this->belongsTo(PilarBsc::class, 'pilar_bsc_id');
  }

  //Has
  public function objetivos()
  {
    return $this->hasMany(PlanejamentoObjetivo::class);
  }
}
