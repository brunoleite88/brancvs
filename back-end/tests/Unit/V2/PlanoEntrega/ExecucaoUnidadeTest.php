<?php

use App\Enums\Atribuicao;
use App\Enums\PerfilEnum;
use App\Enums\StatusEnum;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidateException;
use App\Models\Capacidade;
use App\Models\Entrega;
use App\Models\Perfil;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaProgresso;
use App\Models\TipoCapacidade;
use App\Models\Unidade;
use App\Models\UnidadeIntegrante;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\Repository\UnidadeRepository;
use App\Support\AuthenticatedUsuario;
use App\V2\PlanoEntrega\Execucao\ExecucaoUnidadeAuthorization;
use App\V2\PlanoEntrega\Execucao\ProgressoEntregaHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    AuthenticatedUsuario::clearFakes();
    Mockery::close();
});

function makeExecucaoUsuario(
    array $unidades = [],
    array $capacidades = ['MOD_PENT', 'MOD_PENT_ENTR_PRO_INCL'],
    bool $gestor = false,
    int $nivel = PerfilEnum::COLABORADOR->value,
): Usuario {
    $usuario = (new Usuario())->forceFill([
        'id' => 'usr-' . md5(json_encode([$unidades, $capacidades, $gestor, $nivel])),
        'nome' => 'Servidor Teste',
        'cpf' => '',
        'is_admin' => 0,
    ]);

    $perfil = (new Perfil())->forceFill(['nivel' => $nivel]);
    $caps = new Collection();
    foreach ($capacidades as $codigo) {
        $cap = new Capacidade();
        $cap->setRelation('tipoCapacidade', (new TipoCapacidade())->forceFill(['codigo' => $codigo]));
        $caps->push($cap);
    }
    $perfil->setRelation('capacidades', $caps);
    $usuario->setRelation('perfil', $perfil);

    $areas = new Collection();
    foreach ($unidades as $u) {
        $unidade = (new Unidade())->forceFill([
            'id' => $u['id'],
            'sigla' => $u['sigla'],
            'nome' => $u['nome'],
        ]);
        $integrante = (new UnidadeIntegrante())->forceFill([
            'id' => 'ui-' . $u['id'],
            'unidade_id' => $u['id'],
        ]);
        $integrante->setRelation('unidade', $unidade);

        $atribs = new Collection();
        $atrib = $gestor ? Atribuicao::GESTOR->value : Atribuicao::LOTADO->value;
        $atribs->push((new UnidadeIntegranteAtribuicao())->forceFill(['atribuicao' => $atrib]));
        $integrante->setRelation('atribuicoes', $atribs);
        $areas->push($integrante);
    }
    $usuario->setRelation('areasTrabalho', $areas);

    return $usuario;
}

function makeEntregaComPlano(string $unidadeId, string $statusPlano = StatusEnum::ATIVO->value): PlanoEntregaEntrega
{
    $plano = (new PlanoEntrega())->forceFill([
        'id' => 'plano-1',
        'unidade_id' => $unidadeId,
        'status' => $statusPlano,
    ]);

    $entrega = (new PlanoEntregaEntrega())->forceFill([
        'id' => 'entrega-1',
        'plano_entrega_id' => 'plano-1',
        'unidade_id' => $unidadeId,
        'meta' => ['quantitativo' => 100],
        'realizado' => ['quantitativo' => 25],
    ]);
    $entrega->setRelation('planoEntrega', $plano);
    $entrega->setRelation('entrega', (new Entrega())->forceFill(['tipo_indicador' => 'QUANTIDADE']));

    return $entrega;
}

describe('ProgressoEntregaHelper', function () {
    test('extrai valores numéricos e calcula progresso corretamente com clamping 0..100', function () {
        expect(ProgressoEntregaHelper::extrairValorNumerico(['quantitativo' => 40]))->toBe(40.0)
            ->and(ProgressoEntregaHelper::extrairValorNumerico((object) ['quantitativo' => 40]))->toBe(40.0)
            ->and(ProgressoEntregaHelper::extrairValorNumerico(['porcentagem' => 75]))->toBe(75.0)
            ->and(ProgressoEntregaHelper::extrairValorNumerico(['valor' => 1250.5]))->toBe(1250.5)
            ->and(ProgressoEntregaHelper::extrairValorNumerico(null))->toBeNull()
            ->and(ProgressoEntregaHelper::calcularProgressoRealizado(['quantitativo' => 20], ['quantitativo' => 10]))->toBe(50.0)
            ->and(ProgressoEntregaHelper::calcularProgressoRealizado(['quantitativo' => 20], ['quantitativo' => 30]))->toBe(100.0)
            ->and(ProgressoEntregaHelper::calcularProgressoRealizado(['quantitativo' => 20], ['quantitativo' => 10], 0.0))->toBe(0.0);
    });

    test('monta valor realizado proporcional quando apenas percentual é informado', function () {
        $entrega = makeEntregaComPlano('uni-a');

        expect(ProgressoEntregaHelper::montarValorRealizado($entrega, null, 45.0))->toBe(['quantitativo' => 45])
            ->and(ProgressoEntregaHelper::montarValorRealizado($entrega, 82, 50.0))->toBe(['quantitativo' => 82]);
    });

    test('normaliza link de evidência e bloqueia URLs não HTTP(S)', function () {
        expect(ProgressoEntregaHelper::normalizarLinkEvidencia(' https://sei.ma.gov.br/doc/1 '))->toBe('https://sei.ma.gov.br/doc/1')
            ->and(ProgressoEntregaHelper::normalizarLinkEvidencia('   '))->toBeNull()
            ->and(fn () => ProgressoEntregaHelper::normalizarLinkEvidencia('javascript:alert(1)'))->toThrow(ValidateException::class)
            ->and(fn () => ProgressoEntregaHelper::normalizarLinkEvidencia('nao-eh-url'))->toThrow(ValidateException::class);
    });

    test('normaliza status_execucao e monta dados de sincronização sem incluir meta', function () {
        expect(ProgressoEntregaHelper::normalizarStatusExecucao(null, 0.0))->toBe('NAO_INICIADO')
            ->and(ProgressoEntregaHelper::normalizarStatusExecucao(null, 35.0))->toBe('EM_ANDAMENTO')
            ->and(ProgressoEntregaHelper::normalizarStatusExecucao(null, 100.0))->toBe('CONCLUIDO')
            ->and(ProgressoEntregaHelper::normalizarStatusExecucao('bloqueado', 50.0))->toBe('BLOQUEADO');

        $progresso = (new PlanoEntregaEntregaProgresso())->forceFill([
            'data_progresso' => '2026-12-10 09:30:00',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-12-31',
            'progresso_esperado' => 100,
            'progresso_realizado' => 60,
            'realizado' => ['quantitativo' => 60],
            'registro_execucao' => 'Etapa concluída.',
            'processo_sei' => '00001.000222/2026-00',
            'link_evidencia' => 'https://pge.ma.gov.br/evidencia',
        ]);

        $sync = ProgressoEntregaHelper::dadosSincronizacaoEntrega($progresso, true);
        expect($sync)->not->toHaveKey('meta')
            ->and($sync['progresso_realizado'])->toEqual(60)
            ->and($sync['realizado'])->toBe(['quantitativo' => 60])
            ->and($sync['ultima_evidencia_sei'])->toBe('00001.000222/2026-00')
            ->and($sync['ultimo_link_evidencia'])->toBe('https://pge.ma.gov.br/evidencia');
    });
});

describe('ExecucaoUnidadeAuthorization', function () {
    test('permite consulta e check-in apenas na própria unidade (ou subordinadas) quando usuário setorial', function () {
        Schema::shouldReceive('hasTable')->with('unidades')->andReturn(false);

        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $auth = new ExecucaoUnidadeAuthorization($unidadeRepo);

        $usuarioSetorial = makeExecucaoUsuario([
            ['id' => 'uni-a', 'sigla' => 'PRODT', 'nome' => 'Procuradoria de Dívida Ativa'],
        ]);
        AuthenticatedUsuario::fakeWithAreasDeTrabalho(fn () => $usuarioSetorial);

        expect($auth->exigirConsulta())->toBe($usuarioSetorial)
            ->and($auth->ehEscopoGlobal($usuarioSetorial))->toBeFalse()
            ->and($auth->podeConsultarUnidade($usuarioSetorial, 'uni-a'))->toBeTrue()
            ->and($auth->podeConsultarUnidade($usuarioSetorial, 'uni-b'))->toBeFalse();

        $entregaPropria = makeEntregaComPlano('uni-a', StatusEnum::ATIVO->value);
        $entregaOutraUnidade = makeEntregaComPlano('uni-b', StatusEnum::ATIVO->value);
        $entregaConcluida = makeEntregaComPlano('uni-a', StatusEnum::CONCLUIDO->value);

        expect($auth->podeRegistrarCheckin($usuarioSetorial, $entregaPropria))->toBeTrue()
            ->and($auth->podeRegistrarCheckin($usuarioSetorial, $entregaOutraUnidade))->toBeFalse()
            ->and(fn () => $auth->exigirPermissaoCheckin($usuarioSetorial, $entregaOutraUnidade))->toThrow(ForbiddenException::class)
            ->and(fn () => $auth->exigirPermissaoCheckin($usuarioSetorial, $entregaConcluida))->toThrow(ValidateException::class);
    });

    test('concede escopo global para PGAAE e Comissão de Planejamento e bloqueia usuário sem capacidades/gestão', function () {
        Schema::shouldReceive('hasTable')->with('unidades')->andReturn(false);

        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $auth = new ExecucaoUnidadeAuthorization($unidadeRepo);

        $usuarioPgaae = makeExecucaoUsuario(
            [['id' => 'uni-pgaae', 'sigla' => 'PGAAE', 'nome' => 'Procuradoria-Geral Adjunta para Assuntos Estratégicos']],
            []
        );
        $usuarioCp = makeExecucaoUsuario(
            [['id' => 'uni-cp', 'sigla' => 'CP', 'nome' => 'Comissão de Planejamento']],
            []
        );
        $usuarioSemPermissao = makeExecucaoUsuario(
            [['id' => 'uni-x', 'sigla' => 'OUTRA', 'nome' => 'Outra']],
            []
        );

        expect($auth->ehEscopoGlobal($usuarioPgaae))->toBeTrue()
            ->and($auth->podeConsultarUnidade($usuarioPgaae, 'uni-qualquer'))->toBeTrue()
            ->and($auth->podeRegistrarCheckin($usuarioPgaae, makeEntregaComPlano('uni-qualquer')))->toBeTrue()
            ->and($auth->ehEscopoGlobal($usuarioCp))->toBeTrue()
            ->and($auth->podeRegistrarCheckin($usuarioCp, makeEntregaComPlano('uni-qualquer')))->toBeTrue();

        AuthenticatedUsuario::fakeWithAreasDeTrabalho(fn () => $usuarioSemPermissao);
        expect(fn () => $auth->exigirConsulta())->toThrow(ForbiddenException::class);
    });

    test('autoriza conclusão e cancelamento de conclusão do plano conforme RN_PENT_U e RN_PENT_S', function () {
        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $auth = new ExecucaoUnidadeAuthorization($unidadeRepo);

        $planoAtivo = (new PlanoEntrega())->forceFill(['id' => 'pe-1', 'unidade_id' => 'uni-a', 'status' => StatusEnum::ATIVO->value]);
        $planoConcluido = (new PlanoEntrega())->forceFill(['id' => 'pe-2', 'unidade_id' => 'uni-a', 'status' => StatusEnum::CONCLUIDO->value]);

        $gestorUniA = makeExecucaoUsuario([['id' => 'uni-a', 'sigla' => 'PRODT', 'nome' => 'PRODT']], [], gestor: true);
        $lotadoComCap = makeExecucaoUsuario(
            [['id' => 'uni-a', 'sigla' => 'PRODT', 'nome' => 'PRODT']],
            ['MOD_PENT', 'MOD_PENT_CONC', 'MOD_PENT_CANC_CONCL'],
            gestor: false
        );
        $lotadoSemCap = makeExecucaoUsuario(
            [['id' => 'uni-a', 'sigla' => 'PRODT', 'nome' => 'PRODT']],
            ['MOD_PENT'],
            gestor: false
        );
        $gestorOutraUni = makeExecucaoUsuario([['id' => 'uni-b', 'sigla' => 'PGA', 'nome' => 'PGA']], ['MOD_PENT_CONC'], gestor: true);

        expect($auth->podeConcluirPlano($gestorUniA, $planoAtivo))->toBeTrue()
            ->and($auth->podeConcluirPlano($gestorUniA, $planoConcluido))->toBeFalse()
            ->and($auth->podeCancelarConclusaoPlano($gestorUniA, $planoConcluido))->toBeTrue()
            ->and($auth->podeConcluirPlano($lotadoComCap, $planoAtivo))->toBeTrue()
            ->and($auth->podeCancelarConclusaoPlano($lotadoComCap, $planoConcluido))->toBeTrue()
            ->and($auth->podeConcluirPlano($lotadoSemCap, $planoAtivo))->toBeFalse()
            ->and($auth->podeCancelarConclusaoPlano($lotadoSemCap, $planoConcluido))->toBeFalse()
            ->and($auth->podeConcluirPlano($gestorOutraUni, $planoAtivo))->toBeFalse();
    });

    test('permite delegação apenas para gestor da unidade ou PGAAE/CP e libera check-in ao subordinado responsável', function () {
        Schema::shouldReceive('hasTable')->with('unidades')->andReturn(false);

        $unidadeRepo = Mockery::mock(UnidadeRepository::class);
        $auth = new ExecucaoUnidadeAuthorization($unidadeRepo);

        $gestorUniA = makeExecucaoUsuario([['id' => 'uni-a', 'sigla' => 'PRODT', 'nome' => 'PRODT']], [], gestor: true);
        $subordinado = makeExecucaoUsuario([['id' => 'uni-a', 'sigla' => 'PRODT', 'nome' => 'PRODT']], [], gestor: false);
        $outroServidor = makeExecucaoUsuario([['id' => 'uni-b', 'sigla' => 'PGA', 'nome' => 'PGA']], [], gestor: false);
        $pgaae = makeExecucaoUsuario([['id' => 'uni-pgaae', 'sigla' => 'PGAAE', 'nome' => 'PGAAE']], [], gestor: false);

        $entregaDelegada = makeEntregaComPlano('uni-a', StatusEnum::ATIVO->value);
        $entregaDelegada->responsavel_id = (string) $subordinado->id;

        $entregaConcluida = makeEntregaComPlano('uni-a', StatusEnum::CONCLUIDO->value);
        $entregaConcluida->responsavel_id = (string) $subordinado->id;

        // Quem pode delegar
        expect($auth->podeDelegarEntrega($gestorUniA, $entregaDelegada))->toBeTrue()
            ->and($auth->podeDelegarEntrega($pgaae, $entregaDelegada))->toBeTrue()
            ->and($auth->podeDelegarEntrega($subordinado, $entregaDelegada))->toBeFalse()
            ->and($auth->podeDelegarEntrega($outroServidor, $entregaDelegada))->toBeFalse()
            ->and($auth->podeDelegarEntrega($gestorUniA, $entregaConcluida))->toBeFalse()
            ->and(fn () => $auth->exigirPermissaoDelegacao($subordinado, $entregaDelegada))->toThrow(ForbiddenException::class)
            ->and(fn () => $auth->exigirPermissaoDelegacao($gestorUniA, $entregaConcluida))->toThrow(ValidateException::class);

        // Subordinado responsável consegue registrar check-in na ação delegada mesmo sem MOD_PENT_ENTR_PRO_INCL
        expect($auth->ehResponsavelEntrega($subordinado, $entregaDelegada))->toBeTrue()
            ->and($auth->podeRegistrarCheckin($subordinado, $entregaDelegada))->toBeTrue()
            ->and($auth->podeConsultarEntrega($subordinado, $entregaDelegada))->toBeTrue()
            ->and($auth->podeRegistrarCheckin($subordinado, $entregaConcluida))->toBeFalse()
            ->and($auth->podeRegistrarCheckin($outroServidor, $entregaDelegada))->toBeFalse();
    });
});
