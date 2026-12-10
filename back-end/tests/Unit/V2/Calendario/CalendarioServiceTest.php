<?php

declare(strict_types=1);

use App\Exceptions\ForbiddenException;
use App\Models\Unidade;
use App\Models\Usuario;
use App\V2\Calendario\CalendarioService;
use App\V2\PlanoEntrega\Execucao\ExecucaoUnidadeAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config()->set('database.default', 'sqlite');
    config()->set('database.connections.sqlite', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => false,
    ]);
    DB::purge('sqlite');
    DB::reconnect('sqlite');
});

function criarTabelasCalendarioEmMemoria(): void
{
    if (!Schema::hasTable('unidades')) {
        Schema::create('unidades', function ($t) {
            $t->uuid('id')->primary();
            $t->string('sigla');
            $t->string('nome');
            $t->string('path')->nullable();
            $t->timestamp('data_inativacao')->nullable();
            $t->timestamp('deleted_at')->nullable();
        });
    }

    if (!Schema::hasTable('usuarios')) {
        Schema::create('usuarios', function ($t) {
            $t->uuid('id')->primary();
            $t->string('nome');
            $t->string('apelido')->nullable();
            $t->timestamp('deleted_at')->nullable();
        });
    }

    if (!Schema::hasTable('planos_entregas')) {
        Schema::create('planos_entregas', function ($t) {
            $t->uuid('id')->primary();
            $t->integer('numero')->nullable();
            $t->string('nome');
            $t->string('status');
            $t->uuid('unidade_id');
            $t->timestamp('data_arquivamento')->nullable();
            $t->timestamp('deleted_at')->nullable();
        });
    }

    if (!Schema::hasTable('planos_entregas_entregas')) {
        Schema::create('planos_entregas_entregas', function ($t) {
            $t->uuid('id')->primary();
            $t->uuid('plano_entrega_id');
            $t->uuid('unidade_id')->nullable();
            $t->uuid('responsavel_id')->nullable();
            $t->string('descricao');
            $t->text('descricao_entrega')->nullable();
            $t->timestamp('data_inicio')->nullable();
            $t->timestamp('data_fim')->nullable();
            $t->decimal('progresso_realizado', 5, 2)->default(0);
            $t->timestamp('created_at')->nullable();
            $t->timestamp('deleted_at')->nullable();
        });
    }

    if (!Schema::hasTable('sgpe_iniciativas')) {
        Schema::create('sgpe_iniciativas', function ($t) {
            $t->increments('id');
            $t->string('sigla_unidade');
            $t->string('acao');
            $t->string('prazo')->nullable();
            $t->string('kr_codigo')->nullable();
            $t->timestamp('created_at')->nullable();
        });
    }

    if (!Schema::hasTable('projetos')) {
        Schema::create('projetos', function ($t) {
            $t->uuid('id')->primary();
            $t->string('nome');
            $t->text('descricao')->nullable();
            $t->string('status');
            $t->timestamp('data_inicio')->nullable();
            $t->timestamp('data_fim')->nullable();
            $t->decimal('progresso', 5, 2)->default(0);
            $t->uuid('usuario_id')->nullable();
            $t->timestamp('deleted_at')->nullable();
        });
    }

    if (!Schema::hasTable('projetos_tarefas')) {
        Schema::create('projetos_tarefas', function ($t) {
            $t->uuid('id')->primary();
            $t->uuid('projeto_id');
            $t->uuid('usuario_id')->nullable();
            $t->string('nome');
            $t->text('descricao')->nullable();
            $t->timestamp('data_inicio')->nullable();
            $t->timestamp('data_fim')->nullable();
            $t->boolean('inicio_marco')->default(false);
            $t->boolean('termino_marco')->default(false);
            $t->decimal('progresso', 5, 2)->default(0);
            $t->string('status')->default('INICIADO');
            $t->timestamp('deleted_at')->nullable();
        });
    }

    if (!Schema::hasTable('atividades')) {
        Schema::create('atividades', function ($t) {
            $t->uuid('id')->primary();
            $t->integer('numero')->nullable();
            $t->text('descricao');
            $t->string('status')->default('INICIADO');
            $t->decimal('progresso', 5, 2)->default(0);
            $t->timestamp('data_estipulada_entrega')->nullable();
            $t->timestamp('data_entrega')->nullable();
            $t->timestamp('data_inicio')->nullable();
            $t->timestamp('data_arquivamento')->nullable();
            $t->uuid('usuario_id')->nullable();
            $t->uuid('unidade_id')->nullable();
            $t->timestamp('deleted_at')->nullable();
        });
    }

    if (!Schema::hasTable('relatorios_corregedoria')) {
        Schema::create('relatorios_corregedoria', function ($t) {
            $t->uuid('id')->primary();
            $t->uuid('usuario_id');
            $t->integer('mes');
            $t->integer('ano');
            $t->string('status')->default('RASCUNHO');
            $t->timestamp('deleted_at')->nullable();
        });
    }

    if (!Schema::hasTable('unidades_integrantes')) {
        Schema::create('unidades_integrantes', function ($t) {
            $t->uuid('id')->primary();
            $t->uuid('unidade_id');
            $t->uuid('usuario_id');
            $t->timestamp('deleted_at')->nullable();
        });
    }
}

describe('CalendarioService', function () {
    test('separa eventos SETORIAL e INDIVIDUAL com precisão EXATA e MES_APROXIMADO', function () {
        criarTabelasCalendarioEmMemoria();

        $uId = (string) Str::uuid();
        $outroUId = (string) Str::uuid();
        $userId = (string) Str::uuid();
        $colegaId = (string) Str::uuid();
        $planoId = (string) Str::uuid();
        $projId = (string) Str::uuid();

        DB::table('unidades')->insert([
            ['id' => $uId, 'sigla' => 'ASCOM', 'nome' => 'Assessoria de Comunicação', 'path' => $uId],
            ['id' => $outroUId, 'sigla' => 'PDA', 'nome' => 'Procuradoria da Dívida Ativa', 'path' => $outroUId],
        ]);
        DB::table('usuarios')->insert([
            ['id' => $userId, 'nome' => 'Servidor Teste', 'apelido' => 'Servidor'],
            ['id' => $colegaId, 'nome' => 'Colega Setor', 'apelido' => 'Colega'],
        ]);
        DB::table('unidades_integrantes')->insert([
            ['id' => (string) Str::uuid(), 'unidade_id' => $uId, 'usuario_id' => $userId],
            ['id' => (string) Str::uuid(), 'unidade_id' => $uId, 'usuario_id' => $colegaId],
        ]);
        DB::table('planos_entregas')->insert([
            'id' => $planoId, 'numero' => 10, 'nome' => 'Plano ASCOM', 'status' => 'ATIVO', 'unidade_id' => $uId,
        ]);

        // 1. Ação delegada ao usuário com data exata
        DB::table('planos_entregas_entregas')->insert([
            'id' => (string) Str::uuid(),
            'plano_entrega_id' => $planoId,
            'unidade_id' => $uId,
            'responsavel_id' => $userId,
            'descricao' => 'Publicar portal de indicadores',
            'data_fim' => '2026-12-18 18:00:00',
            'progresso_realizado' => 40,
        ]);

        // 2. Ação do colega ainda com horizonte 2030-12-31, enriquecida por sgpe_iniciativas (Imediato -> Dez/2026)
        DB::table('planos_entregas_entregas')->insert([
            'id' => (string) Str::uuid(),
            'plano_entrega_id' => $planoId,
            'unidade_id' => $uId,
            'responsavel_id' => $colegaId,
            'descricao' => 'Revisar fluxo de comunicação',
            'data_fim' => '2030-12-31 23:59:59',
            'progresso_realizado' => 0,
            'created_at' => '2026-12-04 10:00:00',
        ]);
        DB::table('sgpe_iniciativas')->insert([
            'sigla_unidade' => 'ASCOM',
            'acao' => 'Revisar fluxo de comunicação',
            'prazo' => 'Imediato',
            'kr_codigo' => 'E6.O1.KR1',
            'created_at' => '2026-12-04 10:00:00',
        ]);

        // 3. Marco de projeto atribuído ao usuário
        DB::table('projetos')->insert([
            'id' => $projId,
            'nome' => '[GT-07] Rede de Comunicação',
            'status' => 'INICIADO',
            'usuario_id' => $userId,
        ]);
        DB::table('projetos_tarefas')->insert([
            'id' => (string) Str::uuid(),
            'projeto_id' => $projId,
            'usuario_id' => $userId,
            'nome' => 'Aprovar portaria normativa',
            'data_fim' => '2026-12-22 14:00:00',
            'termino_marco' => 1,
            'status' => 'INICIADO',
        ]);

        // 4. Tarefa operacional do usuário
        DB::table('atividades')->insert([
            'id' => (string) Str::uuid(),
            'numero' => 7,
            'descricao' => 'Consolidar pauta de sustentações',
            'status' => 'INICIADO',
            'data_estipulada_entrega' => '2026-12-15 16:30:00',
            'usuario_id' => $userId,
            'unidade_id' => $uId,
        ]);

        $usuario = (new Usuario())->forceFill(['id' => $userId, 'nome' => 'Servidor Teste', 'apelido' => 'Servidor']);
        $unidade = (new Unidade())->forceFill(['id' => $uId, 'sigla' => 'ASCOM', 'nome' => 'Assessoria de Comunicação']);
        $area = (object) ['unidade_id' => $uId, 'unidade' => $unidade, 'atribuicoes' => collect([(object) ['atribuicao' => 'LOTADO']])];
        $usuario->setRelation('areasTrabalho', collect([$area]));

        $auth = Mockery::mock(ExecucaoUnidadeAuthorization::class);
        $auth->shouldReceive('ehEscopoGlobal')->andReturn(false);
        $auth->shouldReceive('unidadesPermitidasIds')->andReturn([$uId]);
        $auth->shouldReceive('unidadesComDelegacaoIds')->andReturn([$uId]);
        $auth->shouldReceive('podeConsultarUnidade')->with($usuario, $uId)->andReturn(true);
        $auth->shouldReceive('podeConsultarUnidade')->with($usuario, $outroUId)->andReturn(false);

        $service = new CalendarioService($auth);

        // Escopo SETORIAL deve trazer ação fixa, ação aproximada do colega, marco do projeto, tarefa e corregedoria
        $setorial = $service->obterCalendario($usuario, [
            'escopo' => 'SETORIAL',
            'unidade_id' => $uId,
            'data_inicio' => '2026-12-01',
            'data_fim' => '2026-12-31',
        ]);

        expect($setorial['escopo'])->toBe('SETORIAL')
            ->and($setorial['resumo']['mes_aproximado'])->toBe(1)
            ->and($setorial['resumo']['datas_fixas'])->toBe(4)
            ->and(collect($setorial['eventos'])->pluck('titulo')->all())->toContain(
                'Publicar portal de indicadores',
                'Revisar fluxo de comunicação',
                'Aprovar portaria normativa',
                'Consolidar pauta de sustentações'
            );

        // Escopo INDIVIDUAL deve excluir a ação do colega e manter apenas os itens individualizados + corregedoria
        $individual = $service->obterCalendario($usuario, [
            'escopo' => 'INDIVIDUAL',
            'data_inicio' => '2026-12-01',
            'data_fim' => '2026-12-31',
        ]);

        $titulosInd = collect($individual['eventos'])->pluck('titulo')->all();
        expect($individual['escopo'])->toBe('INDIVIDUAL')
            ->and($titulosInd)->toContain(
                'Publicar portal de indicadores',
                'Aprovar portaria normativa',
                'Consolidar pauta de sustentações'
            )
            ->and($titulosInd)->not->toContain('Revisar fluxo de comunicação');

        // Unidade não autorizada deve lançar ForbiddenException
        expect(fn () => $service->obterCalendario($usuario, [
            'escopo' => 'SETORIAL',
            'unidade_id' => $outroUId,
            'data_inicio' => '2026-12-01',
            'data_fim' => '2026-12-31',
        ]))->toThrow(ForbiddenException::class);
    });
});
