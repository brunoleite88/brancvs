<?php

namespace App\Http\Controllers;

use App\Http\Controllers\ControllerBase;
use App\V2\Dev\DevModuleAuthorization;

class IntegracaoServidorController extends ControllerBase {
    public function checkPermissions($action, $request, $service, $unidade, $usuario) {
        $auth = app(DevModuleAuthorization::class);

        switch ($action) {
            case 'QUERY':
            case 'GETBYID':
            case 'SEARCHTEXT':
            case 'SEARCHKEY':
            case 'GETALLIDS':
                $auth->exigirIntegrantePgaae($usuario);
                break;
            default:
                $auth->exigirTecnicoPgaae($usuario);
                break;
        }
    }
}
