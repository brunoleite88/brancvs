<?php

declare(strict_types=1);

namespace App\V2\Planejamento\Kpi;

use App\Exceptions\ForbiddenException;
use App\Models\Usuario;
use App\Support\AuthenticatedUsuario;
use App\Support\UnidadeVinculoChecker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class KpiEstrategicoAuthorization
{
    public const MSG_CONSULTA_NEGADA = 'Usuário sem permissão para consultar o painel de KPIs e KRs estratégicos.';
    public const MSG_EDICAO_FICHA_NEGADA = 'Apenas a Comissão de Planejamento, PGAAE ou Administrador podem editar a ficha técnica e pesos dos KRs.';
    public const MSG_MEDICAO_NEGADA = 'Apenas a Comissão de Planejamento, PGAAE, Administrador ou gestor de unidade vinculada ao KR pode registrar medições do indicador.';

    public function exigirConsulta(): Usuario
    {
        $usuario = AuthenticatedUsuario::withAreasDeTrabalho();
        if ($usuario === null) {
            throw new ForbiddenException(self::MSG_CONSULTA_NEGADA);
        }

        if (
            $this->podeEditarFicha($usuario)
            || UnidadeVinculoChecker::possuiPapelGestor($usuario)
            || UnidadeVinculoChecker::possuiAlgumaCapacidade($usuario, ['MOD_PLAN_INST', 'MOD_PENT'])
        ) {
            return $usuario;
        }

        throw new ForbiddenException(self::MSG_CONSULTA_NEGADA);
    }

    public function podeEditarFicha(Usuario $usuario): bool
    {
        return UnidadeVinculoChecker::pertenceComissaoPlanejamento($usuario)
            || UnidadeVinculoChecker::pertencePgaae($usuario)
            || UnidadeVinculoChecker::ehAdmin($usuario);
    }

    public function podeEditarPesos(Usuario $usuario): bool
    {
        return $this->podeEditarFicha($usuario);
    }

    public function podeRegistrarMedicao(Usuario $usuario, string $objetivoId): bool
    {
        if ($this->podeEditarFicha($usuario)) {
            return true;
        }

        if (!UnidadeVinculoChecker::possuiPapelGestor($usuario)) {
            return false;
        }

        $unidadesGerenciadas = UnidadeVinculoChecker::unidadesGerenciadasIds($usuario);
        if (empty($unidadesGerenciadas)) {
            return false;
        }

        if (
            !Schema::hasTable('planos_entregas_entregas_objetivos')
            || !Schema::hasTable('planos_entregas_entregas')
            || !Schema::hasTable('planos_entregas')
        ) {
            return false;
        }

        return DB::table('planos_entregas_entregas_objetivos as peo')
            ->join('planos_entregas_entregas as pee', 'pee.id', '=', 'peo.entrega_id')
            ->join('planos_entregas as pe', 'pe.id', '=', 'pee.plano_entrega_id')
            ->where('peo.planejamento_objetivo_id', $objetivoId)
            ->whereNull('peo.deleted_at')
            ->whereNull('pee.deleted_at')
            ->whereNull('pe.deleted_at')
            ->whereIn('pe.unidade_id', $unidadesGerenciadas)
            ->exists();
    }
}
