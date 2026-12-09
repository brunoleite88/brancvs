<?php

declare(strict_types=1);

namespace App\V2\Planejamento;

use App\Exceptions\ServerException;
use App\Models\Usuario;
use App\Support\AuthenticatedUsuario;
use App\Support\UnidadeVinculoChecker;

/**
 * Regras de autorização do domínio Planejamento (inclui Cadeia de Valor,
 * Eixos Temáticos, Elementos Estratégicos, Programas Institucionais e Janelas):
 * consulta ampla para usuários com acesso à gestão; edição restrita à Comissão de Planejamento (CP).
 */
class PlanejamentoAuthorization
{
    public const MSG_CONSULTA_NEGADA = 'Usuário sem permissão para consultar o módulo de planejamento.';
    public const MSG_EDICAO_NEGADA = 'Operação restrita a integrantes da unidade Comissão de Planejamento (CP).';

    /** @var list<string> */
    public const CAPACIDADES_CONSULTA = [
        'MENU_GESTAO_ACESSO',
        'MOD_PLAN_INST',
        'MOD_RISCOS_CONS',
        'MOD_RISCOS',
        'MOD_CADV',
        'MOD_PRGT',
        'MOD_EXTM',
        'MOD_TIPO_OBJETIVO',
        'MOD_PAINEL_GER',
        'MOD_RELATORIOS',
    ];

    public function podeConsultar(?Usuario $usuario): bool
    {
        if ($usuario === null) {
            return false;
        }

        if (UnidadeVinculoChecker::pertenceComissaoPlanejamento($usuario)) {
            return true;
        }

        if ($usuario->perfil && in_array((int) $usuario->perfil->nivel, [0, 1, 2], true)) {
            return true;
        }

        return UnidadeVinculoChecker::possuiAlgumaCapacidade($usuario, self::CAPACIDADES_CONSULTA);
    }

    public function podeEditar(?Usuario $usuario): bool
    {
        return UnidadeVinculoChecker::pertenceComissaoPlanejamento($usuario);
    }

    public function exigirUsuarioAutenticado(?Usuario $usuario = null): Usuario
    {
        $usuario = $usuario ?? AuthenticatedUsuario::logged();
        if ($usuario === null) {
            throw new ServerException('CapacidadeSearchText', self::MSG_CONSULTA_NEGADA);
        }

        return $usuario;
    }

    public function exigirConsulta(?Usuario $usuario = null): Usuario
    {
        $usuario = $usuario ?? AuthenticatedUsuario::withAreasDeTrabalho();
        if (!$this->podeConsultar($usuario)) {
            throw new ServerException('CapacidadeSearchText', self::MSG_CONSULTA_NEGADA);
        }

        return $usuario;
    }

    public function exigirEdicaoComissao(
        ?Usuario $usuario = null,
        string $code = 'CapacidadeStore',
        string $mensagem = self::MSG_EDICAO_NEGADA,
    ): Usuario {
        $usuario = $usuario ?? AuthenticatedUsuario::withAreasDeTrabalho();
        if (!$this->podeEditar($usuario)) {
            throw new ServerException($code, $mensagem);
        }

        return $usuario;
    }

    public function checarControllerBase(
        string $action,
        ?Usuario $usuario,
        string $storeCode = 'CapacidadeStore',
        string $updateCode = 'CapacidadeUpdate',
        string $destroyCode = 'CapacidadeDestroy',
        string $editExtra = self::MSG_EDICAO_NEGADA,
    ): void {
        switch ($action) {
            case 'QUERY':
            case 'GETBYID':
            case 'SEARCHTEXT':
            case 'SEARCHKEY':
            case 'GETALLIDS':
                $this->exigirConsulta($usuario);
                break;
            case 'STORE':
                $this->exigirEdicaoComissao($usuario, $storeCode, $editExtra);
                break;
            case 'EDIT':
            case 'UPDATE':
            case 'UPDATEJSON':
                $this->exigirEdicaoComissao($usuario, $updateCode, $editExtra);
                break;
            case 'DESTROY':
                $this->exigirEdicaoComissao($usuario, $destroyCode, $editExtra);
                break;
        }
    }
}
