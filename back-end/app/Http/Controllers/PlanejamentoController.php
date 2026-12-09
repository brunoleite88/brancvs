<?php

namespace App\Http\Controllers;

use App\Http\Controllers\ControllerBase;
use App\V2\Planejamento\PlanejamentoAuthorization;

class PlanejamentoController extends ControllerBase {

    public function checkPermissions($action, $request, $service, $unidade, $usuario) {
        app(PlanejamentoAuthorization::class)->checarControllerBase(
            (string) $action,
            $usuario,
        );
    }

}
