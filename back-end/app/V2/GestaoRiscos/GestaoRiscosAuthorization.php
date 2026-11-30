<?php

declare(strict_types=1);

namespace App\V2\GestaoRiscos;

use App\Exceptions\ServerException;
use App\Models\Usuario;
use App\Support\AuthenticatedUsuario;

class GestaoRiscosAuthorization
{
    public const MSG_ACESSO_NEGADO = 'Usuário sem permissão para esta operação em Gestão de Riscos Institucionais.';

    public function exigirConsultar(): Usuario
    {
        return $this->exigirAlguma(['MOD_RISCOS_CONS', 'MOD_RISCOS', 'MOD_PLAN_INST', 'MOD_PAINEL_GER']);
    }

    public function exigirIncluir(): Usuario
    {
        return $this->exigirAlguma(['MOD_RISCOS_INCL', 'MOD_PLAN_INST_INCL_UNID_INST']);
    }

    public function exigirEditar(): Usuario
    {
        return $this->exigirAlguma(['MOD_RISCOS_EDT', 'MOD_RISCOS_INCL']);
    }

    public function exigirRevisao(): Usuario
    {
        return $this->exigirAlguma(['MOD_RISCOS_REVISAO', 'MOD_RISCOS_EDT']);
    }

    public function exigirContingencia(): Usuario
    {
        return $this->exigirAlguma(['MOD_RISCOS_CONTINGENCIA', 'MOD_RISCOS_EDT']);
    }

    public function exigirExcluir(): Usuario
    {
        return $this->exigirAlguma(['MOD_RISCOS_EXCL']);
    }

    public function resumoPermissoes(Usuario $usuario): array
    {
        $isAdmin = $usuario->perfil && in_array((int) $usuario->perfil->nivel, [0, 1, 2], true);

        return [
            'consultar' => $isAdmin || $this->possuiAlguma($usuario, ['MOD_RISCOS_CONS', 'MOD_RISCOS', 'MOD_PLAN_INST', 'MOD_PAINEL_GER']),
            'incluir' => $isAdmin || $this->possuiAlguma($usuario, ['MOD_RISCOS_INCL']),
            'editar' => $isAdmin || $this->possuiAlguma($usuario, ['MOD_RISCOS_EDT', 'MOD_RISCOS_INCL']),
            'revisar' => $isAdmin || $this->possuiAlguma($usuario, ['MOD_RISCOS_REVISAO', 'MOD_RISCOS_EDT']),
            'contingencia' => $isAdmin || $this->possuiAlguma($usuario, ['MOD_RISCOS_CONTINGENCIA', 'MOD_RISCOS_EDT']),
            'excluir' => $isAdmin || $this->possuiAlguma($usuario, ['MOD_RISCOS_EXCL']),
        ];
    }

    /** @param list<string> $capacidades */
    private function exigirAlguma(array $capacidades): Usuario
    {
        $usuario = AuthenticatedUsuario::withAreasDeTrabalho();
        if ($usuario === null) {
            throw new ServerException('GestaoRiscosCapacidade', self::MSG_ACESSO_NEGADO);
        }

        if ($usuario->perfil && in_array((int) $usuario->perfil->nivel, [0, 1, 2], true)) {
            return $usuario;
        }

        if ($this->possuiAlguma($usuario, $capacidades)) {
            return $usuario;
        }

        throw new ServerException('GestaoRiscosCapacidade', self::MSG_ACESSO_NEGADO);
    }

    /** @param list<string> $capacidades */
    private function possuiAlguma(Usuario $usuario, array $capacidades): bool
    {
        foreach ($capacidades as $cap) {
            if ($usuario->hasPermissionTo($cap)) {
                return true;
            }
        }
        return false;
    }
}
