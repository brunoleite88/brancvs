<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Execucao;

use App\Enums\Atribuicao;
use App\Enums\StatusEnum;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Usuario;
use App\Repository\UnidadeRepository;
use App\Support\AuthenticatedUsuario;
use App\Support\UnidadeVinculoChecker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ExecucaoUnidadeAuthorization
{
    public const MSG_CONSULTA_NEGADA = 'Usuário sem permissão para consultar a execução das ações da unidade.';
    public const MSG_CHECKIN_NEGADO = 'Usuário sem permissão para registrar execução nesta ação setorial.';
    public const MSG_DELEGACAO_NEGADA = 'Apenas o gestor da unidade (ou PGAAE/Comissão de Planejamento) pode delegar o responsável por esta ação.';
    public const MSG_AJUSTE_PRAZO_NEGADO = 'Apenas Administradores, PGAAE ou Comissão de Planejamento podem ajustar prazos de ações setoriais.';

    private const CAPACIDADES_CHECKIN = [
        'MOD_PENT_ENTR_PRO_INCL',
        'MOD_PENT_ENTR_PRO_EDT',
        'MOD_PENT_ENTR_EDT',
    ];

    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    public function exigirConsulta(): Usuario
    {
        $usuario = AuthenticatedUsuario::withAreasDeTrabalho();
        if ($usuario === null) {
            throw new ForbiddenException(self::MSG_CONSULTA_NEGADA);
        }

        if (
            $this->ehEscopoGlobal($usuario)
            || UnidadeVinculoChecker::possuiPapelGestor($usuario)
            || UnidadeVinculoChecker::possuiAlgumaCapacidade($usuario, ['MOD_PENT'])
            || $this->possuiEntregasDelegadas($usuario)
        ) {
            return $usuario;
        }

        throw new ForbiddenException(self::MSG_CONSULTA_NEGADA);
    }

    public function ehEscopoGlobal(Usuario $usuario): bool
    {
        return UnidadeVinculoChecker::pertencePgaae($usuario)
            || UnidadeVinculoChecker::pertenceComissaoPlanejamento($usuario)
            || UnidadeVinculoChecker::possuiAlgumaCapacidade($usuario, ['MOD_PENT_QQR_UND']);
    }

    /** @return list<string> */
    public function unidadesPermitidasIds(Usuario $usuario): array
    {
        $diretas = UnidadeVinculoChecker::unidadesVinculadasIds($usuario);
        if (empty($diretas)) {
            return [];
        }

        if (!Schema::hasTable('unidades')) {
            return $diretas;
        }

        $query = DB::table('unidades')
            ->whereNull('deleted_at')
            ->whereNull('data_inativacao')
            ->where(function ($q) use ($diretas) {
                $q->whereIn('id', $diretas);
                foreach ($diretas as $uid) {
                    $q->orWhere('path', 'LIKE', "%/{$uid}%")
                      ->orWhere('path', 'LIKE', "{$uid}%");
                }
            });

        return $query->pluck('id')->map(fn ($id) => (string) $id)->unique()->values()->all();
    }

    /** @return list<string> */
    public function unidadesComDelegacaoIds(Usuario $usuario): array
    {
        if (
            !$usuario->exists
            || empty($usuario->id)
            || !Schema::hasTable('planos_entregas_entregas')
            || !Schema::hasColumn('planos_entregas_entregas', 'responsavel_id')
            || !Schema::hasTable('planos_entregas')
        ) {
            return [];
        }

        return DB::table('planos_entregas_entregas as pee')
            ->join('planos_entregas as pe', 'pe.id', '=', 'pee.plano_entrega_id')
            ->where('pee.responsavel_id', (string) $usuario->id)
            ->whereNull('pee.deleted_at')
            ->whereNull('pe.deleted_at')
            ->whereNull('pe.data_arquivamento')
            ->pluck('pe.unidade_id')
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function podeConsultarUnidade(Usuario $usuario, string $unidadeId): bool
    {
        if ($this->ehEscopoGlobal($usuario)) {
            return true;
        }

        return in_array($unidadeId, $this->unidadesPermitidasIds($usuario), true)
            || in_array($unidadeId, $this->unidadesComDelegacaoIds($usuario), true);
    }

    public function ehResponsavelEntrega(Usuario $usuario, PlanoEntregaEntrega $entrega): bool
    {
        return !empty($entrega->responsavel_id)
            && !empty($usuario->id)
            && (string) $entrega->responsavel_id === (string) $usuario->id;
    }

    public function possuiEntregasDelegadas(Usuario $usuario): bool
    {
        if (
            !$usuario->exists
            || empty($usuario->id)
            || !Schema::hasTable('planos_entregas_entregas')
            || !Schema::hasColumn('planos_entregas_entregas', 'responsavel_id')
        ) {
            return false;
        }

        return DB::table('planos_entregas_entregas as pee')
            ->join('planos_entregas as pe', 'pe.id', '=', 'pee.plano_entrega_id')
            ->where('pee.responsavel_id', (string) $usuario->id)
            ->whereNull('pee.deleted_at')
            ->whereNull('pe.deleted_at')
            ->whereNull('pe.data_arquivamento')
            ->exists();
    }

    public function podeConsultarEntrega(Usuario $usuario, PlanoEntregaEntrega $entrega): bool
    {
        if ($this->ehResponsavelEntrega($usuario, $entrega)) {
            return true;
        }

        $unidadeAlvo = (string) ($entrega->unidade_id ?: $entrega->planoEntrega?->unidade_id ?: '');

        return $unidadeAlvo === '' || $this->podeConsultarUnidade($usuario, $unidadeAlvo);
    }

    public function podeRegistrarCheckin(Usuario $usuario, PlanoEntregaEntrega $entrega): bool
    {
        $plano = $entrega->planoEntrega;
        if ($plano === null || $plano->status !== StatusEnum::ATIVO->value) {
            return false;
        }

        if ($this->ehResponsavelEntrega($usuario, $entrega)) {
            return true;
        }

        if (!$this->possuiCapacidadeCheckin($usuario)) {
            return false;
        }

        if ($this->ehEscopoGlobal($usuario)) {
            return true;
        }

        $permitidas = $this->unidadesPermitidasIds($usuario);
        $unidadeEntrega = (string) ($entrega->unidade_id ?? '');
        $unidadePlano = (string) ($plano->unidade_id ?? '');

        if ($unidadeEntrega !== '' && in_array($unidadeEntrega, $permitidas, true)) {
            return true;
        }
        if ($unidadePlano !== '' && in_array($unidadePlano, $permitidas, true)) {
            return true;
        }

        if ($usuario->exists && !empty($usuario->id)) {
            if ($unidadeEntrega !== '' && $this->unidadeRepository->isUsuarioGestorRecursivo($unidadeEntrega, (string) $usuario->id)) {
                return true;
            }
            if ($unidadePlano !== '' && $this->unidadeRepository->isUsuarioGestorRecursivo($unidadePlano, (string) $usuario->id)) {
                return true;
            }
        }

        return false;
    }

    public function podeDelegarEntrega(Usuario $usuario, PlanoEntregaEntrega $entrega): bool
    {
        $plano = $entrega->planoEntrega;
        if ($plano === null || $plano->status !== StatusEnum::ATIVO->value) {
            return false;
        }

        if (
            UnidadeVinculoChecker::pertencePgaae($usuario)
            || UnidadeVinculoChecker::pertenceComissaoPlanejamento($usuario)
        ) {
            return true;
        }

        $unidadeEntrega = (string) ($entrega->unidade_id ?? '');
        $unidadePlano = (string) ($plano->unidade_id ?? '');

        if ($unidadeEntrega !== '' && $this->ehGestorDaUnidade($usuario, $unidadeEntrega)) {
            return true;
        }
        if ($unidadePlano !== '' && $this->ehGestorDaUnidade($usuario, $unidadePlano)) {
            return true;
        }

        if ($usuario->exists && !empty($usuario->id)) {
            if ($unidadeEntrega !== '' && $this->unidadeRepository->isUsuarioGestorRecursivo($unidadeEntrega, (string) $usuario->id)) {
                return true;
            }
            if ($unidadePlano !== '' && $this->unidadeRepository->isUsuarioGestorRecursivo($unidadePlano, (string) $usuario->id)) {
                return true;
            }
        }

        return false;
    }

    public function exigirPermissaoDelegacao(Usuario $usuario, PlanoEntregaEntrega $entrega): void
    {
        $plano = $entrega->planoEntrega;
        if ($plano === null || $plano->status !== StatusEnum::ATIVO->value) {
            throw new ValidateException('A delegação de responsável só é permitida em Planos de Ação Setoriais com status ATIVO.');
        }

        if (!$this->podeDelegarEntrega($usuario, $entrega)) {
            throw new ForbiddenException(self::MSG_DELEGACAO_NEGADA);
        }
    }

    public function exigirPermissaoCheckin(Usuario $usuario, PlanoEntregaEntrega $entrega): void
    {
        $plano = $entrega->planoEntrega;
        if ($plano === null || $plano->status !== StatusEnum::ATIVO->value) {
            throw new ValidateException('O registro de execução só é permitido em Planos de Ação Setoriais com status ATIVO.');
        }

        if (!$this->podeRegistrarCheckin($usuario, $entrega)) {
            throw new ForbiddenException(self::MSG_CHECKIN_NEGADO);
        }
    }

    public function podeConcluirPlano(Usuario $usuario, PlanoEntrega $plano): bool
    {
        if ($plano->status !== StatusEnum::ATIVO->value) {
            return false;
        }

        $unidadeId = (string) ($plano->unidade_id ?? '');
        if ($unidadeId === '') {
            return false;
        }

        return $this->ehGestorDaUnidade($usuario, $unidadeId)
            || ($this->ehLotadoNaUnidade($usuario, $unidadeId)
                && UnidadeVinculoChecker::possuiAlgumaCapacidade($usuario, ['MOD_PENT_CONC']));
    }

    public function podeCancelarConclusaoPlano(Usuario $usuario, PlanoEntrega $plano): bool
    {
        if ($plano->status !== StatusEnum::CONCLUIDO->value) {
            return false;
        }

        $unidadeId = (string) ($plano->unidade_id ?? '');
        if ($unidadeId === '') {
            return false;
        }

        return $this->ehGestorDaUnidade($usuario, $unidadeId)
            || ($this->ehLotadoNaUnidade($usuario, $unidadeId)
                && UnidadeVinculoChecker::possuiAlgumaCapacidade($usuario, ['MOD_PENT_CANC_CONCL']));
    }

    private function ehGestorDaUnidade(Usuario $usuario, string $unidadeId): bool
    {
        if ($usuario->relationLoaded('areasTrabalho')) {
            foreach ($usuario->areasTrabalho as $area) {
                $uid = (string) ($area->unidade_id ?? $area->unidade?->id ?? '');
                if ($uid !== $unidadeId || !$area->relationLoaded('atribuicoes')) {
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

        return $usuario->exists && !empty($usuario->id)
            && $this->unidadeRepository->isUsuarioGestorDaUnidade($unidadeId, (string) $usuario->id);
    }

    private function ehLotadoNaUnidade(Usuario $usuario, string $unidadeId): bool
    {
        if ($usuario->relationLoaded('areasTrabalho')) {
            foreach ($usuario->areasTrabalho as $area) {
                $uid = (string) ($area->unidade_id ?? $area->unidade?->id ?? '');
                if ($uid !== $unidadeId || !$area->relationLoaded('atribuicoes')) {
                    continue;
                }
                foreach ($area->atribuicoes as $atrib) {
                    $valor = $atrib->atribuicao instanceof \BackedEnum
                        ? (string) $atrib->atribuicao->value
                        : (string) ($atrib->atribuicao ?? '');
                    if (mb_strtoupper(trim($valor)) === Atribuicao::LOTADO->value) {
                        return true;
                    }
                }
            }
        }

        return $usuario->exists && !empty($usuario->id)
            && $this->unidadeRepository->hasUsuarioLotacao($unidadeId, (string) $usuario->id, false);
    }

    public function podeAjustarPrazo(Usuario $usuario): bool
    {
        $ehAdmin = $usuario->perfil && in_array((int) $usuario->perfil->nivel, [0, 1, 2], true);

        return $ehAdmin
            || UnidadeVinculoChecker::pertencePgaae($usuario)
            || UnidadeVinculoChecker::pertenceComissaoPlanejamento($usuario)
            || UnidadeVinculoChecker::possuiAlgumaCapacidade($usuario, [
                'MOD_PENT_COMISSAO_VALIDAR',
                'MOD_PENT_EDT_ATV_ATV',
                'MOD_PENT_QQR_UND',
            ]);
    }

    public function exigirPermissaoAjustePrazo(Usuario $usuario): void
    {
        if (!$this->podeAjustarPrazo($usuario)) {
            throw new ForbiddenException(self::MSG_AJUSTE_PRAZO_NEGADO);
        }
    }

    private function possuiCapacidadeCheckin(Usuario $usuario): bool
    {
        return UnidadeVinculoChecker::pertencePgaae($usuario)
            || UnidadeVinculoChecker::pertenceComissaoPlanejamento($usuario)
            || UnidadeVinculoChecker::possuiAlgumaCapacidade($usuario, self::CAPACIDADES_CHECKIN);
    }
}
