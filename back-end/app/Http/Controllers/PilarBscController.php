<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\V2\Planejamento\PlanejamentoAuthorization;

class PilarBscController extends ControllerBase
{
    public function checkPermissions($action, $request, $service, $unidade, $usuario)
    {
        app(PlanejamentoAuthorization::class)->checarControllerBase(
            (string) $action,
            $usuario,
        );
    }
}
