<?php

declare(strict_types=1);

namespace App\V2\GestaoRiscos;

use App\Exceptions\ServerException;
use App\Models\Usuario;
use App\Support\AuthenticatedUsuario;
use App\Support\UnidadeVinculoChecker;

class GestaoRiscosAuthorization
{
    public const MSG_ACESSO_NEGADO = 'Usuário sem permissão para esta operação em Gestão de Riscos Institucionais.';
    public const MSG_EDICAO_COMISSAO = 'Edição de riscos restrita a integrantes da unidade Comissão de Planejamento (CP).';

    public function exigirConsultar(): Usuario
    {
        return $this->exigirAlguma(['MOD_RISCOS_CONS', 'MOD_RISCOS', 'MOD_PLAN_INST', 'MOD_PAINEL_GER', 'MENU_GESTAO_ACESSO']);
    }

    public function exigirIncluir(): Usuario
    {
        return $this->exigirIntegranteComissao('CapacidadeStore');
    }

    public function exigirEditar(): Usuario
    {
        return $this->exigirIntegranteComissao('CapacidadeUpdate');
    }

    public function exigirRevisao(): Usuario
    {
        return $this->exigirIntegranteComissao('CapacidadeUpdate');
    }

    public function exigirContingencia(): Usuario
    {
        return $this->exigirIntegranteComissao('CapacidadeUpdate');
    }

    public function exigirExcluir(): Usuario
    {
        return $this->exigirIntegranteComissao('CapacidadeDestroy');
    }

    public function resumoPermissoes(Usuario $usuario): array
    {
        $isAdmin = $usuario->perfil && in_array((int) $usuario->perfil->nivel, [0, 1, 2], true);
        $ehComissao = UnidadeVinculoChecker::pertenceComissaoPlanejamento($usuario);

        return [
            'consultar' => $ehComissao || $isAdmin || $this->possuiAlguma($usuario, ['MOD_RISCOS_CONS', 'MOD_RISCOS', 'MOD_PLAN_INST', 'MOD_PAINEL_GER', 'MENU_GESTAO_ACESSO']),
            'incluir' => $ehComissao,
            'editar' => $ehComissao,
            'revisar' => $ehComissao,
            'contingencia' => $ehComissao,
            'excluir' => $ehComissao,
        ];
    }

    private function exigirIntegranteComissao(string $code): Usuario
    {
        $usuario = AuthenticatedUsuario::withAreasDeTrabalho();
        if ($usuario === null || !UnidadeVinculoChecker::pertenceComissaoPlanejamento($usuario)) {
            throw new ServerException($code, self::MSG_EDICAO_COMISSAO);
        }

        return $usuario;
    }

    /** @param list<string> $capacidades */
    private function exigirAlguma(array $capacidades): Usuario
    {
        $usuario = AuthenticatedUsuario::withAreasDeTrabalho();
        if ($usuario === null) {
            throw new ServerException('GestaoRiscosCapacidade', self::MSG_ACESSO_NEGADO);
        }

        if (UnidadeVinculoChecker::pertenceComissaoPlanejamento($usuario)) {
            return $usuario;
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
