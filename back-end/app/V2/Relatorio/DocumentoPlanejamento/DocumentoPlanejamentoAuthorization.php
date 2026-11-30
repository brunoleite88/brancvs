<?php

declare(strict_types=1);

namespace App\V2\Relatorio\DocumentoPlanejamento;

use App\Exceptions\ServerException;
use App\Models\Usuario;
use App\Support\AuthenticatedUsuario;

class DocumentoPlanejamentoAuthorization
{
    /** @var list<string> */
    public const CAPACIDADES = [
        'MOD_RELATORIOS',
        'MOD_PLAN_INST',
    ];

    public const MSG_ACESSO_NEGADO = 'Acesso negado ao Documento Final do Planejamento.';

    public function usuarioAutorizado(): Usuario
    {
        $usuario = AuthenticatedUsuario::withAreasDeTrabalho();
        if ($usuario === null) {
            throw new ServerException('RelatorioCapacidade', self::MSG_ACESSO_NEGADO);
        }

        foreach (self::CAPACIDADES as $capacidade) {
            if ($usuario->hasPermissionTo($capacidade)) {
                return $usuario;
            }
        }

        throw new ServerException('RelatorioCapacidade', self::MSG_ACESSO_NEGADO);
    }
}
