<?php

namespace App\Http\Controllers;

use App\Http\Controllers\ControllerBase;
use App\Exceptions\ServerException;


class PlanoEntregaEntregaProgressoController extends ControllerBase {

    public $updatable = [
        'data_progresso',
        'data_inicio',
        'data_fim',
        'homologado',
        'meta',
        'realizado',
        'progresso_esperado',
        'progresso_realizado',
        'registro_execucao',
        'processo_sei',
        'link_evidencia',
        'status_execucao',
    ];

    public function checkPermissions($action, $request, $service, $unidade, $usuario) {
        switch ($action) {
            case 'STORE':
                $entity = $request->input('entity', []);
                if (!empty($entity['id'])) {
                    if (!$usuario->hasPermissionTo('MOD_PENT_ENTR_PRO_EDT') && !$usuario->hasPermissionTo('MOD_PENT_ENTR_PRO_INCL')) {
                        throw new ServerException("CapacidadeStore", "Edição não realizada");
                    }
                } elseif (!$usuario->hasPermissionTo('MOD_PENT_ENTR_PRO_INCL')) {
                    throw new ServerException("CapacidadeStore", "Inserção não realizada");
                }
                break;
            case 'EDIT':
            case 'UPDATE':
                if (!$usuario->hasPermissionTo('MOD_PENT_ENTR_PRO_EDT')) throw new ServerException("CapacidadeStore", "Edição não realizada");
                break;
            case 'DESTROY':
                if (!$usuario->hasPermissionTo('MOD_PENT_ENTR_PRO_EXCL')) {
                    throw new ServerException("CapacidadeStore", "Exclusão não realizada");
                }
                break;
            case 'QUERY':
            case 'GETBYID':
                if (!$usuario->hasPermissionTo('MOD_PENT')) throw new ServerException("CapacidadeStore", "Consulta não realizada");
                break;
        }
    }

}
