<?php

declare(strict_types=1);

use App\Exceptions\ForbiddenException;
use App\Models\Usuario;
use App\V2\Planejamento\Kpi\KpiCalculoHelper;
use App\V2\Planejamento\Kpi\KpiEstrategicoAuthorization;
use App\V2\Planejamento\Kpi\KpiEstrategicoService;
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

function criarTabelasKpiEmMemoria(): void
{
    Schema::create('eixos_tematicos', function ($t) {
        $t->uuid('id')->primary();
        $t->string('nome');
        $t->string('cor')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });

    Schema::create('usuarios', function ($t) {
        $t->uuid('id')->primary();
        $t->string('nome');
        $t->string('apelido')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });

    Schema::create('unidades', function ($t) {
        $t->uuid('id')->primary();
        $t->string('sigla');
        $t->string('nome');
        $t->timestamp('deleted_at')->nullable();
    });

    Schema::create('planejamentos_objetivos', function ($t) {
        $t->uuid('id')->primary();
        $t->string('nome');
        $t->integer('sequencia')->default(1);
        $t->uuid('eixo_tematico_id')->nullable();
        $t->uuid('objetivo_pai_id')->nullable();
        $t->boolean('integra_okr')->default(true);
        $t->string('unidade_medida')->nullable();
        $t->string('polaridade')->default('MAIOR_MELHOR');
        $t->decimal('baseline', 15, 2)->nullable();
        $t->decimal('meta_final', 15, 2)->nullable();
        $t->integer('ano_meta_final')->nullable();
        $t->text('metas_anuais')->nullable();
        $t->decimal('valor_apurado', 15, 2)->nullable();
        $t->date('data_ultima_apuracao')->nullable();
        $t->string('periodicidade')->default('TRIMESTRAL');
        $t->text('formula_calculo')->nullable();
        $t->string('fonte_verificacao')->nullable();
        $t->timestamps();
        $t->timestamp('deleted_at')->nullable();
    });

    Schema::create('planejamentos_objetivos_medicoes', function ($t) {
        $t->uuid('id')->primary();
        $t->uuid('planejamento_objetivo_id');
        $t->uuid('usuario_id')->nullable();
        $t->date('data_referencia');
        $t->decimal('valor_apurado', 15, 2);
        $t->text('observacao')->nullable();
        $t->string('processo_sei')->nullable();
        $t->string('link_evidencia')->nullable();
        $t->timestamps();
        $t->timestamp('deleted_at')->nullable();
    });

    Schema::create('planos_entregas', function ($t) {
        $t->uuid('id')->primary();
        $t->integer('numero')->nullable();
        $t->string('nome');
        $t->string('status');
        $t->uuid('unidade_id');
        $t->timestamp('data_arquivamento')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });

    Schema::create('planos_entregas_entregas', function ($t) {
        $t->uuid('id')->primary();
        $t->uuid('plano_entrega_id');
        $t->uuid('unidade_id')->nullable();
        $t->uuid('responsavel_id')->nullable();
        $t->string('descricao');
        $t->decimal('progresso_realizado', 5, 2)->default(0);
        $t->timestamp('data_fim')->nullable();
        $t->timestamp('ultimo_progresso_at')->nullable();
        $t->text('ultimo_registro_execucao')->nullable();
        $t->string('ultima_evidencia_sei')->nullable();
        $t->string('ultimo_link_evidencia')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });

    Schema::create('planos_entregas_entregas_objetivos', function ($t) {
        $t->uuid('id')->primary();
        $t->uuid('planejamento_objetivo_id');
        $t->uuid('entrega_id');
        $t->decimal('peso', 6, 2)->default(1.00);
        $t->timestamps();
        $t->timestamp('deleted_at')->nullable();
    });
}

describe('KpiCalculoHelper', function () {
    test('infere ficha técnica inicial corretamente para diferentes formatos de KR da PGE-MA', function () {
        $pct = KpiCalculoHelper::inferirFichaInicialDoNome('[E1.O1.KR1] KR1: Aumentar em 20% o volume de créditos recuperados até 2028');
        $zero = KpiCalculoHelper::inferirFichaInicialDoNome('[E5.O6.KR1] KR1: Manter em zero a perda de prazos processuais peremptórios até 2030');
        $brl = KpiCalculoHelper::inferirFichaInicialDoNome('[E3.O1.KR1] KR1: Captar R$ 2 milhões em recursos externos até 2029');
        $nota = KpiCalculoHelper::inferirFichaInicialDoNome('[E8.O2.KR2] KR2: Alcançar nota 9 na escala de transparência interna até 2030');
        $qtd = KpiCalculoHelper::inferirFichaInicialDoNome('[E5.O7.KR1] KR1: Nomear 25 servidores aprovados em concurso até 2028');

        expect($pct['unidade_medida'])->toBe('%')
            ->and($pct['meta_final'])->toBe(20.0)
            ->and($pct['ano_meta_final'])->toBe(2028)
            ->and($zero['polaridade'])->toBe('MENOR_MELHOR')
            ->and($zero['meta_final'])->toBe(0.0)
            ->and($zero['unidade_medida'])->toBe('ocorrências')
            ->and($brl['unidade_medida'])->toBe('R$ milhões')
            ->and($brl['meta_final'])->toBe(2.0)
            ->and($nota['unidade_medida'])->toBe('nota')
            ->and($nota['meta_final'])->toBe(9.0)
            ->and($qtd['unidade_medida'])->toBe('qtd')
            ->and($qtd['meta_final'])->toBe(25.0);
    });

    test('calcula atingimento KPI para polaridade MAIOR_MELHOR e MENOR_MELHOR', function () {
        expect(KpiCalculoHelper::calcularAtingimentoKpi(0.0, 20.0, 10.0, 'MAIOR_MELHOR'))->toBe(50.0)
            ->and(KpiCalculoHelper::calcularAtingimentoKpi(10.0, 20.0, 15.0, 'MAIOR_MELHOR'))->toBe(50.0)
            ->and(KpiCalculoHelper::calcularAtingimentoKpi(0.0, 0.0, 0.0, 'MENOR_MELHOR'))->toBe(100.0)
            ->and(KpiCalculoHelper::calcularAtingimentoKpi(0.0, 0.0, 2.0, 'MENOR_MELHOR'))->toBe(0.0)
            ->and(KpiCalculoHelper::calcularAtingimentoKpi(100.0, 40.0, 70.0, 'MENOR_MELHOR'))->toBe(50.0);
    });

    test('calcula rollup ponderado diferenciando pesos estratégicos das ações', function () {
        $ponderado = KpiCalculoHelper::calcularRollupPonderado([
            ['progresso' => 100.0, 'peso' => 3.0],
            ['progresso' => 0.0, 'peso' => 1.0],
        ]);

        // Média simples seria 50%, mas ponderada (300 / 4) é 75%
        expect($ponderado)->toBe(75.0);
    });
});

describe('KpiEstrategicoService', function () {
    test('calcula rollup ponderado, registra/remove medições, atualiza ficha e pesos com autorização', function () {
        criarTabelasKpiEmMemoria();

        $eixoId = (string) Str::uuid();
        $objPaiId = (string) Str::uuid();
        $krId = (string) Str::uuid();
        $unidadeId = (string) Str::uuid();
        $planoId = (string) Str::uuid();
        $entrega1 = (string) Str::uuid();
        $entrega2 = (string) Str::uuid();
        $vinc1 = (string) Str::uuid();
        $vinc2 = (string) Str::uuid();
        $userId = (string) Str::uuid();

        DB::table('eixos_tematicos')->insert(['id' => $eixoId, 'nome' => 'Eixo 1 - Eficiência Fiscal', 'cor' => '#1e293b']);
        DB::table('usuarios')->insert(['id' => $userId, 'nome' => 'Gestor Planejamento', 'apelido' => 'Gestor']);
        DB::table('unidades')->insert(['id' => $unidadeId, 'sigla' => 'PDA', 'nome' => 'Procuradoria da Dívida Ativa']);
        DB::table('planejamentos_objetivos')->insert([
            'id' => $objPaiId,
            'nome' => 'O1: Fortalecer recuperação de créditos',
            'eixo_tematico_id' => $eixoId,
            'objetivo_pai_id' => null,
            'integra_okr' => 0,
        ]);
        DB::table('planejamentos_objetivos')->insert([
            'id' => $krId,
            'nome' => '[E1.O1.KR1] KR1: Aumentar em 20% o volume de créditos recuperados até 2028',
            'eixo_tematico_id' => $eixoId,
            'objetivo_pai_id' => $objPaiId,
            'integra_okr' => 1,
            'unidade_medida' => '%',
            'polaridade' => 'MAIOR_MELHOR',
            'baseline' => 0,
            'meta_final' => 20,
            'ano_meta_final' => 2028,
            'metas_anuais' => json_encode(['2026' => 10, '2027' => 15, '2028' => 20]),
            'periodicidade' => 'TRIMESTRAL',
        ]);
        DB::table('planos_entregas')->insert([
            'id' => $planoId, 'numero' => 1, 'nome' => 'Plano PDA', 'status' => 'ATIVO', 'unidade_id' => $unidadeId,
        ]);
        DB::table('planos_entregas_entregas')->insert([
            ['id' => $entrega1, 'plano_entrega_id' => $planoId, 'unidade_id' => $unidadeId, 'descricao' => 'Ação estruturante', 'progresso_realizado' => 100, 'data_fim' => '2028-12-31'],
            ['id' => $entrega2, 'plano_entrega_id' => $planoId, 'unidade_id' => $unidadeId, 'descricao' => 'Ação auxiliar', 'progresso_realizado' => 0, 'data_fim' => '2028-12-31'],
        ]);
        DB::table('planos_entregas_entregas_objetivos')->insert([
            ['id' => $vinc1, 'planejamento_objetivo_id' => $krId, 'entrega_id' => $entrega1, 'peso' => 1.0],
            ['id' => $vinc2, 'planejamento_objetivo_id' => $krId, 'entrega_id' => $entrega2, 'peso' => 1.0],
        ]);

        $usuario = (new Usuario())->forceFill(['id' => $userId, 'nome' => 'Gestor Planejamento', 'apelido' => 'Gestor']);

        $auth = Mockery::mock(KpiEstrategicoAuthorization::class);
        $auth->shouldReceive('podeEditarFicha')->andReturn(true);
        $auth->shouldReceive('podeEditarPesos')->andReturn(true);
        $auth->shouldReceive('podeRegistrarMedicao')->andReturn(true);

        $service = new KpiEstrategicoService($auth);

        // 1. Pesos iguais (1 e 1) => rollup = 50%
        $painelInicial = $service->obterPainelKpis($usuario, ['ano' => 2026]);
        expect($painelInicial['resumo']['progresso_ponderado_acoes'])->toBe(50.0)
            ->and($painelInicial['eixos'][0]['krs'][0]['meta_ano'])->toBe(10.0)
            ->and($painelInicial['eixos'][0]['krs'][0]['atingimento_kpi'])->toBeNull();

        // 2. Atualizar pesos para 3 e 1 => rollup = 75%
        $detPesos = $service->atualizarPesosEntregas($usuario, $krId, [
            ['vinculo_id' => $vinc1, 'peso' => 3.0],
            ['vinculo_id' => $vinc2, 'peso' => 1.0],
        ]);
        expect($detPesos['kr']['progresso_ponderado_acoes'])->toBe(75.0)
            ->and($detPesos['kr']['soma_pesos'])->toBe(4.0);

        // 3. Registrar 2 medições e confirmar sincronização da mais recente (8 de meta 10 => 80% atingido, farol NO_ALVO)
        $service->registrarMedicao($usuario, $krId, [
            'data_referencia' => '2026-06-30',
            'valor_apurado' => 4.0,
            'processo_sei' => '0001000-01.2026.8.10.0001',
        ]);
        $detMed2 = $service->registrarMedicao($usuario, $krId, [
            'data_referencia' => '2026-09-30',
            'valor_apurado' => 8.0,
            'processo_sei' => '0002000-02.2026.8.10.0001',
            'observacao' => 'Apuração 3º trimestre SEFAZ',
        ]);

        expect($detMed2['kr']['valor_apurado'])->toBe(8.0)
            ->and($detMed2['kr']['atingimento_kpi'])->toBe(80.0)
            ->and($detMed2['kr']['farol'])->toBe('NO_ALVO')
            ->and($detMed2['medicoes'])->toHaveCount(2);

        // 4. Excluir a medição mais recente => reverte automaticamente para 4.0 (40% atingido)
        $medicaoRecenteId = $detMed2['medicoes'][0]['id'];
        $detAposDelete = $service->excluirMedicao($usuario, $medicaoRecenteId);
        expect($detAposDelete['kr']['valor_apurado'])->toBe(4.0)
            ->and($detAposDelete['kr']['atingimento_kpi'])->toBe(40.0)
            ->and($detAposDelete['medicoes'])->toHaveCount(1);

        // 5. Bloqueio de edição quando sem permissão
        $authRestrito = Mockery::mock(KpiEstrategicoAuthorization::class);
        $authRestrito->shouldReceive('podeEditarFicha')->andReturn(false);
        $authRestrito->shouldReceive('podeEditarPesos')->andReturn(false);
        $serviceRestrito = new KpiEstrategicoService($authRestrito);

        expect(fn () => $serviceRestrito->atualizarPesosEntregas($usuario, $krId, [
            ['vinculo_id' => $vinc1, 'peso' => 2.0],
        ]))->toThrow(ForbiddenException::class);
    });
});
