<?php

declare(strict_types=1);

namespace App\V2\PainelGerencial\Validators;

use App\Exceptions\ForbiddenException;
use App\Models\Usuario;
use App\Support\UnidadeVinculoChecker;

class PainelAuthorizationValidator
{
    /**
     * Valida se o usuário exerce papel de gestor ou integra PGAAE / Comissão de Planejamento.
     */
    public function validar(?Usuario $usuario): void
    {
        if (!UnidadeVinculoChecker::podeAcessarPainelGerencial($usuario)) {
            throw new ForbiddenException('Usuário não possui acesso aos Painéis Gerenciais.');
        }
    }
}
