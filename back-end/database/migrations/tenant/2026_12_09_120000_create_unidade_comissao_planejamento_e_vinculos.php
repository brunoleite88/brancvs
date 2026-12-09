<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const USUARIOS_INICIAIS_CP = [
        'admin@pge.ma.gov.br',
        'gestor.pgaae@pge.ma.gov.br',
        'brunoleite@pge.ma.gov.br',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('unidades') || !Schema::hasTable('usuarios')) {
            return;
        }

        $now = now();
        $pgaae = DB::table('unidades')->where('sigla', 'PGAAE')->whereNull('deleted_at')->first();
        $pgeMa = DB::table('unidades')->where('sigla', 'PGE-MA')->whereNull('deleted_at')->first();
        $pai = $pgaae ?? $pgeMa;

        if (!$pai) {
            return;
        }

        $comissaoId = $this->garantirUnidadeComissao($pai, $now);

        foreach (self::USUARIOS_INICIAIS_CP as $email) {
            $this->vincularUsuarioPorEmail($email, $comissaoId, 'COLABORADOR', $now);
        }

        if ($pgaae) {
            $this->vincularUsuarioPorEmail('admin@pge.ma.gov.br', $pgaae->id, 'COLABORADOR', $now);
        }

        $this->garantirCapacidadesComissaoPlanejamento($now);
    }

    public function down(): void
    {
        if (!Schema::hasTable('unidades')) {
            return;
        }

        $cp = DB::table('unidades')->where('sigla', 'CP')->where('nome', 'Comissão de Planejamento')->first();
        if ($cp) {
            if (Schema::hasTable('unidades_integrantes') && Schema::hasTable('unidades_integrantes_atribuicoes')) {
                $uiIds = DB::table('unidades_integrantes')->where('unidade_id', $cp->id)->pluck('id');
                if ($uiIds->isNotEmpty()) {
                    DB::table('unidades_integrantes_atribuicoes')->whereIn('unidade_integrante_id', $uiIds)->delete();
                }
                DB::table('unidades_integrantes')->where('unidade_id', $cp->id)->delete();
            }
            DB::table('unidades')->where('id', $cp->id)->delete();
        }
    }

    private function garantirUnidadeComissao(object $pai, $now): string
    {
        $existente = DB::table('unidades')
            ->where(function ($q) {
                $q->where('sigla', 'CP')
                  ->orWhere('nome', 'Comissão de Planejamento');
            })
            ->whereNull('deleted_at')
            ->first();

        if ($existente) {
            return (string) $existente->id;
        }

        $id = (string) Str::uuid();
        $path = !empty($pai->path) ? "{$pai->path}/{$pai->id}" : (string) $pai->id;
        $codigo = $this->proximoCodigoUnidade();

        DB::table('unidades')->insert([
            'id' => $id,
            'codigo' => $codigo,
            'sigla' => 'CP',
            'nome' => 'Comissão de Planejamento',
            'instituidora' => 0,
            'executora' => 1,
            'informal' => 0,
            'unidade_pai_id' => $pai->id,
            'path' => $path,
            'entidade_id' => $pai->entidade_id,
            'cidade_id' => $pai->cidade_id,
            'codigo_orgao' => $pai->codigo_orgao ?? '20000',
            'atividades_arquivamento_automatico' => 0,
            'atividades_avaliacao_automatico' => 0,
            'planos_prazo_comparecimento' => 10,
            'planos_tipo_prazo_comparecimento' => 'DIAS',
            'distribuicao_forma_contagem_prazos' => 'DIAS_UTEIS',
            'entrega_forma_contagem_prazos' => 'HORAS_UTEIS',
            'autoedicao_subordinadas' => 1,
            'etiquetas' => '[]',
            'notificacoes' => '{"enviar_petrvs":true,"enviar_email":true,"enviar_whatsapp":true,"nao_notificar":[]}',
            'unidade_antiga' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }

    private function proximoCodigoUnidade(): string
    {
        $codigos = DB::table('unidades')->pluck('codigo')->all();
        $max = 0;
        foreach ($codigos as $codigo) {
            if (preg_match('/^PGE-(\d+)$/', (string) $codigo, $m)) {
                $num = (int) $m[1];
                if ($num > $max) {
                    $max = $num;
                }
            }
        }

        return sprintf('PGE-%03d', $max + 1);
    }

    private function vincularUsuarioPorEmail(string $email, string $unidadeId, string $atribuicao, $now): void
    {
        if (!Schema::hasTable('unidades_integrantes') || !Schema::hasTable('unidades_integrantes_atribuicoes')) {
            return;
        }

        $usuarioId = DB::table('usuarios')
            ->where('email', $email)
            ->whereNull('deleted_at')
            ->value('id');

        if (!$usuarioId) {
            return;
        }

        $integrante = DB::table('unidades_integrantes')
            ->where('usuario_id', $usuarioId)
            ->where('unidade_id', $unidadeId)
            ->first();

        if (!$integrante) {
            $integranteId = (string) Str::uuid();
            DB::table('unidades_integrantes')->insert([
                'id' => $integranteId,
                'usuario_id' => $usuarioId,
                'unidade_id' => $unidadeId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $integranteId = (string) $integrante->id;
            if ($integrante->deleted_at !== null) {
                DB::table('unidades_integrantes')
                    ->where('id', $integranteId)
                    ->update(['deleted_at' => null, 'updated_at' => $now]);
            }
        }

        $atrib = DB::table('unidades_integrantes_atribuicoes')
            ->where('unidade_integrante_id', $integranteId)
            ->where('atribuicao', $atribuicao)
            ->first();

        if (!$atrib) {
            DB::table('unidades_integrantes_atribuicoes')->insert([
                'id' => (string) Str::uuid(),
                'unidade_integrante_id' => $integranteId,
                'atribuicao' => $atribuicao,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } elseif ($atrib->deleted_at !== null) {
            DB::table('unidades_integrantes_atribuicoes')
                ->where('id', $atrib->id)
                ->update(['deleted_at' => null, 'updated_at' => $now]);
        }
    }

    private function garantirCapacidadesComissaoPlanejamento($now): void
    {
        if (!Schema::hasTable('perfis') || !Schema::hasTable('tipos_capacidades') || !Schema::hasTable('capacidades')) {
            return;
        }

        $perfilId = DB::table('perfis')
            ->where('nivel', 4)
            ->whereNull('deleted_at')
            ->value('id');

        if (!$perfilId) {
            return;
        }

        $codigos = [
            'MOD_PLAN_INST',
            'MOD_PLAN_INST_INCL',
            'MOD_PLAN_INST_EDT',
            'MOD_PLAN_INST_EXCL',
            'MOD_PLAN_JANELA_EDT',
            'MOD_RISCOS',
            'MOD_RISCOS_CONS',
            'MOD_RISCOS_INCL',
            'MOD_RISCOS_EDT',
            'MOD_RISCOS_REVISAO',
            'MOD_RISCOS_CONTINGENCIA',
            'MOD_RISCOS_EXCL',
            'MOD_CADV',
            'MOD_CADV_INCL',
            'MOD_CADV_EDT',
            'MOD_CADV_EXCL',
            'MOD_PRGT',
            'MOD_PRGT_INCL',
            'MOD_PRGT_EDT',
            'MOD_PRGT_CONCL',
            'MOD_PRGT_EXCL',
            'MOD_EXTM',
            'MOD_EXTM_INCL',
            'MOD_EXTM_EDT',
            'MOD_EXTM_EXCL',
            'MOD_TIPO_OBJETIVO',
            'MOD_PENT_COMISSAO_CONS',
            'MOD_PENT_COMISSAO_VALIDAR',
        ];

        $tipos = DB::table('tipos_capacidades')
            ->whereIn('codigo', $codigos)
            ->whereNull('deleted_at')
            ->pluck('id');

        foreach ($tipos as $tipoId) {
            $existe = DB::table('capacidades')
                ->where('perfil_id', $perfilId)
                ->where('tipo_capacidade_id', $tipoId)
                ->whereNull('deleted_at')
                ->exists();

            if (!$existe) {
                DB::table('capacidades')->insert([
                    'id' => (string) Str::uuid(),
                    'perfil_id' => $perfilId,
                    'tipo_capacidade_id' => $tipoId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
};
