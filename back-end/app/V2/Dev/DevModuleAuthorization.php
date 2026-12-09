<?php

declare(strict_types=1);

namespace App\V2\Dev;

use App\Exceptions\ServerException;
use App\Models\Usuario;
use App\Support\AuthenticatedUsuario;
use App\Support\UnidadeVinculoChecker;

/**
 * Regras de autorização do Módulo Desenvolvedor:
 * - Consulta (Logs, Auditoria e histórico de integrações): qualquer integrante da PGAAE.
 * - Execução/exclusão técnica (Rotina de Integração): integrante da PGAAE com perfil técnico (Desenvolvedor/Admin Master ou MOD_DEV_TUDO).
 * - Personificação: dupla trava PGAAE + is_admin = 1.
 */
class DevModuleAuthorization
{
    public const MSG_PGAAE_NEGADA = 'Acesso ao Módulo Desenvolvedor restrito a integrantes da unidade PGAAE.';
    public const MSG_TECNICO_NEGADA = 'Operação técnica restrita a integrantes da PGAAE com perfil técnico autorizado.';
    public const MSG_IMPERSONATE_NEGADA = 'Personificação restrita a integrantes da PGAAE com permissão de administrador.';

    public function podeAcessar(?Usuario $usuario): bool
    {
        return UnidadeVinculoChecker::pertencePgaae($usuario);
    }

    public function podeExecutarTecnico(?Usuario $usuario): bool
    {
        return $this->podeAcessar($usuario) && UnidadeVinculoChecker::ehPerfilTecnicoDev($usuario);
    }

    public function podePersonificar(?Usuario $usuario): bool
    {
        return $usuario !== null
            && $this->podeAcessar($usuario)
            && $usuario->canImpersonate();
    }

    public function exigirIntegrantePgaae(?Usuario $usuario = null, string $code = 'CapacidadeSearchText'): Usuario
    {
        $usuario = $usuario ?? AuthenticatedUsuario::withAreasDeTrabalho();
        if (!$this->podeAcessar($usuario)) {
            throw new ServerException($code, self::MSG_PGAAE_NEGADA);
        }

        return $usuario;
    }

    public function exigirTecnicoPgaae(?Usuario $usuario = null, string $code = 'CapacidadeStore'): Usuario
    {
        $usuario = $usuario ?? AuthenticatedUsuario::withAreasDeTrabalho();
        if (!$this->podeExecutarTecnico($usuario)) {
            throw new ServerException($code, self::MSG_TECNICO_NEGADA);
        }

        return $usuario;
    }
}
