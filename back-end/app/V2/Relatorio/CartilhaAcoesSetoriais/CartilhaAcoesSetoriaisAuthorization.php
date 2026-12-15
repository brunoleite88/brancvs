<?php

declare(strict_types=1);

namespace App\V2\Relatorio\CartilhaAcoesSetoriais;

use App\Exceptions\ServerException;
use App\Models\Usuario;
use App\Repository\UnidadeRepository;
use App\Support\AuthenticatedUsuario;
use App\Support\UnidadeVinculoChecker;

/**
 * Regras de acesso e escopo da Cartilha de Ações Setoriais:
 * - Acesso liberado para: Comissão de Planejamento (CP), Admin (nível <= 2),
 *   MOD_PLAN_INST, MOD_RELATORIO_PE, MOD_RELATORIO_PE_TODAS_UNIDADES e MOD_RELATORIOS.
 * - Escopo total (todas as unidades / qualquer unidade): Comissão de Planejamento,
 *   Admin (nível <= 2), MOD_PLAN_INST e MOD_RELATORIO_PE_TODAS_UNIDADES.
 * - Demais usuários: restritos às suas unidades vinculadas (e subordinadas se gestor).
 */
class CartilhaAcoesSetoriaisAuthorization
{
    /** @var list<string> */
    public const CAPACIDADES_CONSULTA = [
        'MOD_RELATORIO_PE',
        'MOD_RELATORIO_PE_TODAS_UNIDADES',
        'MOD_PLAN_INST',
        'MOD_RELATORIOS',
    ];

    /** @var list<string> */
    public const CAPACIDADES_ESCOPO_TOTAL = [
        'MOD_PLAN_INST',
        'MOD_RELATORIO_PE_TODAS_UNIDADES',
    ];

    public const MSG_ACESSO_NEGADO = 'Acesso negado à Cartilha de Ações Setoriais.';
    public const MSG_UNIDADE_NAO_AUTORIZADA = 'Você não possui permissão para consultar a cartilha da unidade selecionada.';

    public function usuarioAutorizado(): Usuario
    {
        $usuario = AuthenticatedUsuario::withAreasDeTrabalho();
        if ($usuario === null) {
            throw new ServerException('RelatorioCapacidade', self::MSG_ACESSO_NEGADO);
        }

        if ($this->podeConsultar($usuario)) {
            return $usuario;
        }

        throw new ServerException('RelatorioCapacidade', self::MSG_ACESSO_NEGADO);
    }

    public function podeConsultar(?Usuario $usuario): bool
    {
        if ($usuario === null) {
            return false;
        }

        if ($this->temEscopoTotal($usuario)) {
            return true;
        }

        return UnidadeVinculoChecker::possuiAlgumaCapacidade($usuario, self::CAPACIDADES_CONSULTA);
    }

    public function temEscopoTotal(?Usuario $usuario): bool
    {
        if ($usuario === null) {
            return false;
        }

        if ((int) ($usuario->is_admin ?? 0) === 1 || $this->ehAdmin($usuario)) {
            return true;
        }

        if (UnidadeVinculoChecker::pertenceComissaoPlanejamento($usuario)) {
            return true;
        }

        return UnidadeVinculoChecker::possuiAlgumaCapacidade($usuario, self::CAPACIDADES_ESCOPO_TOTAL);
    }

    /**
     * Retorna null quando o usuário tem escopo total (todas as unidades);
     * caso contrário, retorna a lista de UUIDs das unidades permitidas.
     *
     * @return list<string>|null
     */
    public function unidadesPermitidasIds(Usuario $usuario, UnidadeRepository $unidadeRepository): ?array
    {
        if ($this->temEscopoTotal($usuario)) {
            return null;
        }

        $vinculadas = UnidadeVinculoChecker::unidadesVinculadasIds($usuario);
        if ($vinculadas === []) {
            return [];
        }

        if (UnidadeVinculoChecker::possuiPapelGestor($usuario)) {
            $hierarquia = $unidadeRepository->idsNaHierarquiaDe($vinculadas);
            return array_values(array_unique(array_merge($vinculadas, $hierarquia)));
        }

        return $vinculadas;
    }

    /**
     * Valida se o usuário pode consultar a unidade solicitada (impede bypass/IDOR via query string).
     */
    public function validarAcessoUnidade(Usuario $usuario, ?string $unidadeId, UnidadeRepository $unidadeRepository): void
    {
        if ($unidadeId === null || $unidadeId === '') {
            return;
        }

        $permitidas = $this->unidadesPermitidasIds($usuario, $unidadeRepository);
        if ($permitidas === null) {
            return;
        }

        if (!in_array($unidadeId, $permitidas, true)) {
            throw new ServerException('RelatorioCapacidade', self::MSG_UNIDADE_NAO_AUTORIZADA);
        }
    }

    private function ehAdmin(Usuario $usuario): bool
    {
        if (!$usuario->relationLoaded('perfil') && !empty($usuario->perfil_id) && $usuario->exists) {
            $usuario->loadMissing('perfil');
        }

        $nivel = $usuario->perfil?->nivel;

        return $nivel !== null && (int) $nivel <= 2;
    }
}
