<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Comissao;

use App\Exceptions\ServerException;
use App\Models\PlanoEntrega;
use App\Models\Usuario;
use App\Services\UsuarioService;
use App\Support\AuthenticatedUsuario;
use App\Support\UnidadeVinculoChecker;

class ComissaoAuthorization
{
    public const MSG_ACESSO_NEGADO = 'Usuário sem permissão para esta operação no fluxo da Comissão de Planejamento.';

    public function exigirConsultaBasica(): Usuario
    {
        return $this->exigirAlguma([
            'MOD_PENT',
            'MOD_PLAN_INST',
            'MOD_PLAN_JANELA_EDT',
            'MOD_PENT_COMISSAO_CONS',
            'MOD_PENT_COMISSAO_VALIDAR',
        ]);
    }

    public function exigirGerirJanelas(): Usuario
    {
        $usuario = AuthenticatedUsuario::withAreasDeTrabalho();
        if ($usuario === null || !UnidadeVinculoChecker::pertenceComissaoPlanejamento($usuario)) {
            throw new ServerException('CapacidadeStore', 'Gestão de janelas restrita a integrantes da unidade Comissão de Planejamento (CP).');
        }

        return $usuario;
    }

    public function exigirComissaoConsultar(): Usuario
    {
        return $this->exigirAlguma(['MOD_PENT_COMISSAO_CONS', 'MOD_PENT_COMISSAO_VALIDAR']);
    }

    public function exigirComissaoValidar(): Usuario
    {
        return $this->exigirAlguma(['MOD_PENT_COMISSAO_VALIDAR']);
    }

    public function exigirSubmeterUnidade(PlanoEntrega $planoEntrega): Usuario
    {
        $usuario = AuthenticatedUsuario::withAreasDeTrabalho();
        if ($usuario === null) {
            throw new ServerException('ComissaoCapacidade', self::MSG_ACESSO_NEGADO);
        }

        if ($this->ehAdmin($usuario) || $usuario->hasPermissionTo('MOD_PENT_QQR_UND')) {
            return $usuario;
        }

        $usuarioService = app(UsuarioService::class);
        $ehGestor = $usuarioService->isGestorUnidade($planoEntrega->unidade_id, incluiDelegado: true);
        $ehLotado = $usuario->unidades()->where('unidade_id', $planoEntrega->unidade_id)->exists()
            && $usuario->hasPermissionTo('MOD_PENT_LIB_HOMOL');

        if ($ehGestor || $ehLotado) {
            return $usuario;
        }

        throw new ServerException('ComissaoCapacidade', 'Apenas o gestor da unidade executora ou usuário lotado com MOD_PENT_LIB_HOMOL pode submeter/reenviar o plano.');
    }

    public function resumoPermissoes(Usuario $usuario): array
    {
        $admin = $this->ehAdmin($usuario);

        return [
            'gerir_janelas' => UnidadeVinculoChecker::pertenceComissaoPlanejamento($usuario),
            'comissao_consultar' => $admin || $this->possuiAlguma($usuario, ['MOD_PENT_COMISSAO_CONS', 'MOD_PENT_COMISSAO_VALIDAR']),
            'comissao_validar' => $admin || $this->possuiAlguma($usuario, ['MOD_PENT_COMISSAO_VALIDAR']),
        ];
    }

    public function ehAdmin(Usuario $usuario): bool
    {
        return $usuario->perfil && in_array((int) $usuario->perfil->nivel, [0, 1, 2], true);
    }

    /** @param list<string> $capacidades */
    private function exigirAlguma(array $capacidades): Usuario
    {
        $usuario = AuthenticatedUsuario::withAreasDeTrabalho();
        if ($usuario === null) {
            throw new ServerException('ComissaoCapacidade', self::MSG_ACESSO_NEGADO);
        }

        if ($this->ehAdmin($usuario) || $this->possuiAlguma($usuario, $capacidades)) {
            return $usuario;
        }

        throw new ServerException('ComissaoCapacidade', self::MSG_ACESSO_NEGADO);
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
