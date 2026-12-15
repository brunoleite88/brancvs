<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Atribuicao;
use App\Models\Unidade;
use App\Models\Usuario;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Verificação centralizada de vínculo do usuário com unidades estratégicas/técnicas
 * (Comissão de Planejamento e PGAAE), suportando áreas carregadas e vínculo via CPF.
 */
final class UnidadeVinculoChecker
{
    public static function pertenceComissaoPlanejamento(?Usuario $usuario): bool
    {
        return self::pertenceUnidade(
            $usuario,
            fn (?object $unidade): bool => self::matchComissaoPlanejamento($unidade),
            function (Builder $q): void {
                $q->where('un.sigla', 'CP')
                  ->orWhere('un.nome', 'LIKE', '%Comissão de Planejamento%')
                  ->orWhere('un.nome', 'LIKE', '%Comissao de Planejamento%');
            }
        );
    }

    public static function pertencePgaae(?Usuario $usuario): bool
    {
        return self::pertenceUnidade(
            $usuario,
            fn (?object $unidade): bool => self::matchPgaae($unidade),
            function (Builder $q): void {
                $q->where('un.sigla', 'PGAAE')
                  ->orWhere('un.sigla', 'LIKE', 'PGAAE-%')
                  ->orWhere('un.nome', 'LIKE', '%Assuntos Estratégicos%')
                  ->orWhere('un.nome', 'LIKE', '%Assuntos Estrategicos%');
            }
        );
    }

    public static function ehPerfilTecnicoDev(?Usuario $usuario): bool
    {
        if ($usuario === null) {
            return false;
        }

        if (!$usuario->relationLoaded('perfil') && !empty($usuario->perfil_id)) {
            $usuario->loadMissing('perfil');
        }

        $nivel = $usuario->perfil?->nivel;
        if ($nivel !== null && in_array((int) $nivel, [0, 1], true)) {
            return true;
        }

        return self::possuiAlgumaCapacidade($usuario, ['MOD_DEV_TUDO']);
    }

    public static function possuiPapelGestor(?Usuario $usuario): bool
    {
        if ($usuario === null) {
            return false;
        }

        if ($usuario->relationLoaded('areasTrabalho')) {
            foreach ($usuario->areasTrabalho as $area) {
                if (!$area->relationLoaded('atribuicoes')) {
                    continue;
                }
                foreach ($area->atribuicoes as $atrib) {
                    $valor = $atrib->atribuicao instanceof \BackedEnum
                        ? (string) $atrib->atribuicao->value
                        : (string) ($atrib->atribuicao ?? '');
                    if (in_array(mb_strtoupper(trim($valor)), Atribuicao::chefia(), true)) {
                        return true;
                    }
                }
            }
        }

        if ($usuario->relationLoaded('gerenciaTitular') && $usuario->getRelation('gerenciaTitular') !== null) {
            return true;
        }

        foreach (['gerencias', 'gerenciasSubstitutas', 'gerenciasDelegadas'] as $relacao) {
            if ($usuario->relationLoaded($relacao)) {
                $itens = $usuario->getRelation($relacao);
                if ($itens !== null && $itens->isNotEmpty()) {
                    return true;
                }
            }
        }

        if (
            !$usuario->exists
            || !Schema::hasTable('unidades_integrantes_atribuicoes')
            || !Schema::hasTable('unidades_integrantes')
            || !Schema::hasTable('unidades')
        ) {
            return false;
        }

        $usuarioIds = self::resolverUsuarioIds($usuario);
        if (empty($usuarioIds)) {
            return false;
        }

        return DB::table('unidades_integrantes_atribuicoes as uia')
            ->join('unidades_integrantes as ui', 'ui.id', '=', 'uia.unidade_integrante_id')
            ->join('unidades as un', 'un.id', '=', 'ui.unidade_id')
            ->whereIn('ui.usuario_id', $usuarioIds)
            ->whereIn('uia.atribuicao', Atribuicao::chefia())
            ->whereNull('uia.deleted_at')
            ->whereNull('ui.deleted_at')
            ->whereNull('un.deleted_at')
            ->exists();
    }

    public static function podeAcessarPainelGerencial(?Usuario $usuario): bool
    {
        return self::possuiPapelGestor($usuario)
            || self::pertencePgaae($usuario)
            || self::pertenceComissaoPlanejamento($usuario);
    }

    public static function podeAcessarCockpitGabinete(?Usuario $usuario): bool
    {
        if (!self::pertencePgaae($usuario)) {
            return false;
        }

        return (int) ($usuario?->is_admin ?? 0) === 1
            || self::ehPerfilTecnicoDev($usuario)
            || self::possuiAlgumaCapacidade($usuario, ['MOD_PAINEL_COCKPIT']);
    }

    /** @return list<string> */
    public static function unidadesVinculadasIds(?Usuario $usuario): array
    {
        if ($usuario === null) {
            return [];
        }

        $ids = [];
        if ($usuario->relationLoaded('areasTrabalho')) {
            foreach ($usuario->areasTrabalho as $area) {
                $uid = (string) ($area->unidade_id ?? $area->unidade?->id ?? '');
                if ($uid !== '') {
                    $ids[] = $uid;
                }
            }
        }

        if (!$usuario->exists || !Schema::hasTable('unidades_integrantes') || !Schema::hasTable('unidades')) {
            return array_values(array_unique($ids));
        }

        $usuarioIds = self::resolverUsuarioIds($usuario);
        if (empty($usuarioIds)) {
            return array_values(array_unique($ids));
        }

        $query = DB::table('unidades_integrantes as ui')
            ->join('unidades as un', 'un.id', '=', 'ui.unidade_id')
            ->whereIn('ui.usuario_id', $usuarioIds)
            ->whereNull('ui.deleted_at')
            ->whereNull('un.deleted_at')
            ->whereNull('un.data_inativacao');

        if (Schema::hasTable('unidades_integrantes_atribuicoes')) {
            $query->whereExists(function (Builder $sub): void {
                $sub->select(DB::raw(1))
                    ->from('unidades_integrantes_atribuicoes as uia')
                    ->whereColumn('uia.unidade_integrante_id', 'ui.id')
                    ->whereNull('uia.deleted_at');
            });
        }

        $dbIds = $query->pluck('un.id')->map(fn ($id) => (string) $id)->all();

        return array_values(array_unique(array_merge($ids, $dbIds)));
    }

    public static function possuiVinculoUnidade(?Usuario $usuario, string $unidadeId): bool
    {
        if ($usuario === null || $unidadeId === '') {
            return false;
        }

        return in_array($unidadeId, self::unidadesVinculadasIds($usuario), true);
    }

    public static function possuiAlgumaCapacidade(?Usuario $usuario, array $capacidades): bool
    {
        if ($usuario === null || empty($capacidades)) {
            return false;
        }

        if ($usuario->relationLoaded('perfil') && $usuario->perfil?->relationLoaded('capacidades')) {
            return $usuario->perfil->capacidades->contains(
                fn ($cap) => in_array($cap->tipoCapacidade?->codigo ?? null, $capacidades, true)
            );
        }

        if (!$usuario->exists && !($usuario instanceof \Mockery\MockInterface)) {
            return false;
        }

        if (!method_exists($usuario, 'hasPermissionTo')) {
            return false;
        }

        foreach ($capacidades as $capacidade) {
            if ($usuario->hasPermissionTo($capacidade)) {
                return true;
            }
        }

        return false;
    }

    private static function matchComissaoPlanejamento(?object $unidade): bool
    {
        if ($unidade === null) {
            return false;
        }

        $sigla = mb_strtoupper(trim((string) ($unidade->sigla ?? '')));
        $nome = self::normalizarTexto((string) ($unidade->nome ?? ''));

        return $sigla === 'CP' || str_contains($nome, 'COMISSAO DE PLANEJAMENTO');
    }

    private static function matchPgaae(?object $unidade): bool
    {
        if ($unidade === null) {
            return false;
        }

        $sigla = mb_strtoupper(trim((string) ($unidade->sigla ?? '')));
        $nome = self::normalizarTexto((string) ($unidade->nome ?? ''));

        return $sigla === 'PGAAE'
            || str_starts_with($sigla, 'PGAAE-')
            || str_contains($nome, 'ASSUNTOS ESTRATEGICOS');
    }

    private static function normalizarTexto(string $texto): string
    {
        return mb_strtoupper(Str::ascii(trim($texto)));
    }

    /**
     * @param callable(?object): bool $matchMemoria
     * @param callable(Builder): void $matchQuery
     */
    private static function pertenceUnidade(?Usuario $usuario, callable $matchMemoria, callable $matchQuery): bool
    {
        if ($usuario === null) {
            return false;
        }

        if ($usuario->relationLoaded('areasTrabalho')) {
            foreach ($usuario->areasTrabalho as $area) {
                $unidade = $area->unidade ?? null;
                if ($unidade instanceof Unidade || is_object($unidade)) {
                    if ($matchMemoria($unidade)) {
                        return true;
                    }
                }
            }
        }

        if (!$usuario->exists || !Schema::hasTable('unidades_integrantes') || !Schema::hasTable('unidades')) {
            return false;
        }

        $usuarioIds = self::resolverUsuarioIds($usuario);
        if (empty($usuarioIds)) {
            return false;
        }

        $query = DB::table('unidades_integrantes as ui')
            ->join('unidades as un', 'un.id', '=', 'ui.unidade_id')
            ->whereIn('ui.usuario_id', $usuarioIds)
            ->whereNull('ui.deleted_at')
            ->whereNull('un.deleted_at')
            ->where(function (Builder $q) use ($matchQuery): void {
                $matchQuery($q);
            });

        if (Schema::hasTable('unidades_integrantes_atribuicoes')) {
            $query->whereExists(function (Builder $sub): void {
                $sub->select(DB::raw(1))
                    ->from('unidades_integrantes_atribuicoes as uia')
                    ->whereColumn('uia.unidade_integrante_id', 'ui.id')
                    ->whereNull('uia.deleted_at');
            });
        }

        return $query->exists();
    }

    /** @return list<string> */
    private static function resolverUsuarioIds(Usuario $usuario): array
    {
        $usuarioIds = [];
        $id = $usuario->getKey();
        if (!empty($id)) {
            $usuarioIds[] = (string) $id;
        }

        $cpf = trim((string) ($usuario->cpf ?? ''));
        if ($cpf !== '' && Schema::hasTable('usuarios')) {
            $idsPorCpf = DB::table('usuarios')
                ->where('cpf', $cpf)
                ->whereNull('deleted_at')
                ->pluck('id')
                ->map(fn ($rowId) => (string) $rowId)
                ->all();
            if (!empty($idsPorCpf)) {
                $usuarioIds = array_values(array_unique(array_merge($usuarioIds, $idsPorCpf)));
            }
        }

        return $usuarioIds;
    }
}
