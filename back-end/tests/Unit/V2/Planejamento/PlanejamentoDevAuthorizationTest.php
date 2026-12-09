<?php

use App\Enums\PerfilEnum;
use App\Exceptions\ServerException;
use App\Models\Perfil;
use App\Models\Unidade;
use App\Models\UnidadeIntegrante;
use App\Models\Usuario;
use App\Support\AuthenticatedUsuario;
use App\Support\UnidadeVinculoChecker;
use App\V2\Dev\DevModuleAuthorization;
use App\V2\GestaoRiscos\GestaoRiscosAuthorization;
use App\V2\Planejamento\PlanejamentoAuthorization;
use App\V2\PlanoEntrega\Comissao\ComissaoAuthorization;
use Illuminate\Support\Collection;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    AuthenticatedUsuario::clearFakes();
});

function makeUsuarioUnidades(
    int $nivel,
    array $unidades = [],
    int $isAdmin = 0,
): Usuario {
    $usuario = new Usuario([
        'id' => 'usr-' . $nivel . '-' . count($unidades) . '-' . $isAdmin,
        'nome' => 'Usuário Teste',
        'cpf' => '',
        'is_admin' => $isAdmin,
    ]);
    $usuario->setRelation('perfil', new Perfil(['nivel' => $nivel]));

    $areas = new Collection();
    foreach ($unidades as $idx => $dados) {
        $unidade = new Unidade([
            'id' => 'uni-' . $idx,
            'sigla' => $dados['sigla'],
            'nome' => $dados['nome'],
        ]);
        $integrante = new UnidadeIntegrante([
            'id' => 'ui-' . $idx,
            'unidade_id' => $unidade->id,
        ]);
        $integrante->setRelation('unidade', $unidade);
        $areas->push($integrante);
    }

    $usuario->setRelation('areasTrabalho', $areas);

    return $usuario;
}

describe('UnidadeVinculoChecker e Planejamento / Riscos / Janelas', function () {
    test('reconhece integrante da Comissão de Planejamento por sigla ou nome', function () {
        $porSigla = makeUsuarioUnidades(PerfilEnum::UNIDADE->value, [
            ['sigla' => 'CP', 'nome' => 'Comissão de Planejamento'],
        ]);
        $porNomeSemAcento = makeUsuarioUnidades(PerfilEnum::COLABORADOR->value, [
            ['sigla' => 'PLAN', 'nome' => 'Comissao de Planejamento'],
        ]);
        $outraUnidade = makeUsuarioUnidades(PerfilEnum::ADMINISTRADOR_MASTER->value, [
            ['sigla' => 'PGAAE', 'nome' => 'Procuradoria-Geral Adjunta para Assuntos Estratégicos'],
        ]);

        expect(UnidadeVinculoChecker::pertenceComissaoPlanejamento($porSigla))->toBeTrue()
            ->and(UnidadeVinculoChecker::pertenceComissaoPlanejamento($porNomeSemAcento))->toBeTrue()
            ->and(UnidadeVinculoChecker::pertenceComissaoPlanejamento($outraUnidade))->toBeFalse();
    });

    test('permite consulta fora da CP mas bloqueia edição até mesmo para Admin/Dev fora da CP', function () {
        $auth = new PlanejamentoAuthorization();

        $adminForaCp = makeUsuarioUnidades(PerfilEnum::DESENVOLVEDOR->value, [
            ['sigla' => 'PGE-MA', 'nome' => 'Procuradoria Geral do Estado (Sede)'],
        ], isAdmin: 1);

        expect($auth->podeConsultar($adminForaCp))->toBeTrue()
            ->and($auth->podeEditar($adminForaCp))->toBeFalse()
            ->and(fn () => $auth->checarControllerBase('STORE', $adminForaCp))->toThrow(ServerException::class)
            ->and(fn () => $auth->checarControllerBase('UPDATE', $adminForaCp))->toThrow(ServerException::class)
            ->and(fn () => $auth->checarControllerBase('EDIT', $adminForaCp))->toThrow(ServerException::class)
            ->and(fn () => $auth->checarControllerBase('DESTROY', $adminForaCp))->toThrow(ServerException::class);

        $auth->checarControllerBase('QUERY', $adminForaCp);
        $auth->checarControllerBase('GETBYID', $adminForaCp);
    });

    test('libera edição de Planejamento, Programas, Cadeia, Eixos e Janelas exclusivamente para CP', function () {
        $membroCp = makeUsuarioUnidades(PerfilEnum::UNIDADE->value, [
            ['sigla' => 'CP', 'nome' => 'Comissão de Planejamento'],
        ]);

        $planAuth = new PlanejamentoAuthorization();
        expect($planAuth->podeEditar($membroCp))->toBeTrue();
        $planAuth->checarControllerBase('STORE', $membroCp);
        $planAuth->checarControllerBase('UPDATE', $membroCp);
        $planAuth->checarControllerBase('DESTROY', $membroCp);

        AuthenticatedUsuario::fakeWithAreasDeTrabalho(fn () => $membroCp);
        $comissaoAuth = new ComissaoAuthorization();
        expect($comissaoAuth->exigirGerirJanelas())->toBe($membroCp);

        $adminSemCp = makeUsuarioUnidades(PerfilEnum::ADMINISTRADOR_MASTER->value, [
            ['sigla' => 'PGE-MA', 'nome' => 'Sede'],
        ]);
        AuthenticatedUsuario::fakeWithAreasDeTrabalho(fn () => $adminSemCp);
        expect($comissaoAuth->resumoPermissoes($adminSemCp)['gerir_janelas'])->toBeFalse()
            ->and(fn () => $comissaoAuth->exigirGerirJanelas())->toThrow(ServerException::class);
    });

    test('GestaoRiscosAuthorization permite consulta ampla e bloqueia inclusão/edição/revisão fora da CP', function () {
        $riscosAuth = new GestaoRiscosAuthorization();

        $adminForaCp = makeUsuarioUnidades(PerfilEnum::DESENVOLVEDOR->value, [
            ['sigla' => 'PGE-MA', 'nome' => 'Sede'],
        ], isAdmin: 1);
        AuthenticatedUsuario::fakeWithAreasDeTrabalho(fn () => $adminForaCp);

        expect($riscosAuth->exigirConsultar())->toBe($adminForaCp)
            ->and($riscosAuth->resumoPermissoes($adminForaCp)['consultar'])->toBeTrue()
            ->and($riscosAuth->resumoPermissoes($adminForaCp)['incluir'])->toBeFalse()
            ->and($riscosAuth->resumoPermissoes($adminForaCp)['editar'])->toBeFalse()
            ->and(fn () => $riscosAuth->exigirIncluir())->toThrow(ServerException::class)
            ->and(fn () => $riscosAuth->exigirEditar())->toThrow(ServerException::class)
            ->and(fn () => $riscosAuth->exigirRevisao())->toThrow(ServerException::class)
            ->and(fn () => $riscosAuth->exigirContingencia())->toThrow(ServerException::class)
            ->and(fn () => $riscosAuth->exigirExcluir())->toThrow(ServerException::class);

        $membroCp = makeUsuarioUnidades(PerfilEnum::COLABORADOR->value, [
            ['sigla' => 'CP', 'nome' => 'Comissão de Planejamento'],
        ]);
        AuthenticatedUsuario::fakeWithAreasDeTrabalho(fn () => $membroCp);

        expect($riscosAuth->exigirIncluir())->toBe($membroCp)
            ->and($riscosAuth->exigirEditar())->toBe($membroCp)
            ->and($riscosAuth->exigirRevisao())->toBe($membroCp)
            ->and($riscosAuth->exigirContingencia())->toBe($membroCp)
            ->and($riscosAuth->exigirExcluir())->toBe($membroCp)
            ->and($riscosAuth->resumoPermissoes($membroCp)['editar'])->toBeTrue();
    });
});

describe('DevModuleAuthorization (PGAAE)', function () {
    test('bloqueia Desenvolvedor is_admin fora da PGAAE e libera acesso na PGAAE conforme nível', function () {
        $devAuth = new DevModuleAuthorization();

        $devExterno = makeUsuarioUnidades(PerfilEnum::DESENVOLVEDOR->value, [
            ['sigla' => 'PGE-MA', 'nome' => 'Procuradoria Geral do Estado'],
        ], isAdmin: 1);

        expect($devAuth->podeAcessar($devExterno))->toBeFalse()
            ->and($devAuth->podeExecutarTecnico($devExterno))->toBeFalse()
            ->and($devAuth->podePersonificar($devExterno))->toBeFalse()
            ->and(fn () => $devAuth->exigirIntegrantePgaae($devExterno))->toThrow(ServerException::class)
            ->and(fn () => $devAuth->exigirTecnicoPgaae($devExterno))->toThrow(ServerException::class);

        $pgaaeColaborador = makeUsuarioUnidades(PerfilEnum::COLABORADOR->value, [
            ['sigla' => 'PGAAE', 'nome' => 'Procuradoria-Geral Adjunta para Assuntos Estratégicos'],
        ]);

        expect($devAuth->podeAcessar($pgaaeColaborador))->toBeTrue()
            ->and($devAuth->podeExecutarTecnico($pgaaeColaborador))->toBeFalse()
            ->and($devAuth->podePersonificar($pgaaeColaborador))->toBeFalse()
            ->and(fn () => $devAuth->exigirTecnicoPgaae($pgaaeColaborador))->toThrow(ServerException::class);

        $pgaaeMasterSemAdmin = makeUsuarioUnidades(PerfilEnum::ADMINISTRADOR_MASTER->value, [
            ['sigla' => 'PGAAE', 'nome' => 'Procuradoria-Geral Adjunta para Assuntos Estratégicos'],
        ], isAdmin: 0);

        expect($devAuth->podeAcessar($pgaaeMasterSemAdmin))->toBeTrue()
            ->and($devAuth->podeExecutarTecnico($pgaaeMasterSemAdmin))->toBeTrue()
            ->and($devAuth->podePersonificar($pgaaeMasterSemAdmin))->toBeFalse();

        $pgaaeMasterComAdmin = makeUsuarioUnidades(PerfilEnum::ADMINISTRADOR_MASTER->value, [
            ['sigla' => 'PGAAE', 'nome' => 'Procuradoria-Geral Adjunta para Assuntos Estratégicos'],
        ], isAdmin: 1);

        expect($devAuth->podePersonificar($pgaaeMasterComAdmin))->toBeTrue()
            ->and(UnidadeVinculoChecker::podeAcessarCockpitGabinete($pgaaeMasterComAdmin))->toBeTrue()
            ->and(UnidadeVinculoChecker::podeAcessarCockpitGabinete($devExterno))->toBeFalse()
            ->and(UnidadeVinculoChecker::podeAcessarCockpitGabinete($pgaaeColaborador))->toBeFalse();
    });
});
