<?php

use App\Enums\Atribuicao;
use App\Enums\PerfilEnum;
use App\Exceptions\ForbiddenException;
use App\Models\Perfil;
use App\Models\Unidade;
use App\Models\UnidadeIntegrante;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\V2\PainelGerencial\Validators\PainelAuthorizationValidator;
use Illuminate\Support\Collection;
use Tests\TestCase;

uses(TestCase::class);

function makeUsuarioPainel(int $nivel, array $atribuicoesPorUnidade = [], int $isAdmin = 0): Usuario
{
    $usuario = new Usuario([
        'id' => 'usr-' . $nivel . '-' . count($atribuicoesPorUnidade) . '-' . $isAdmin,
        'nome' => 'Usuário Teste',
        'cpf' => '',
        'is_admin' => $isAdmin,
    ]);
    $usuario->setRelation('perfil', new Perfil(['nivel' => $nivel]));

    $areas = new Collection();
    foreach ($atribuicoesPorUnidade as $idx => $item) {
        $unidade = new Unidade([
            'id' => 'uni-' . $idx,
            'sigla' => $item['sigla'],
            'nome' => $item['nome'],
        ]);
        $integrante = new UnidadeIntegrante([
            'id' => 'ui-' . $idx,
            'unidade_id' => $unidade->id,
        ]);
        $integrante->setRelation('unidade', $unidade);

        $atribs = new Collection();
        foreach ($item['atribuicoes'] as $atribValor) {
            $atribs->push(new UnidadeIntegranteAtribuicao(['atribuicao' => $atribValor]));
        }
        $integrante->setRelation('atribuicoes', $atribs);
        $areas->push($integrante);
    }

    $usuario->setRelation('areasTrabalho', $areas);

    return $usuario;
}

describe('PainelAuthorizationValidator', function () {
    test('permite acesso para gestor titular, substituto ou delegado', function () {
        $validator = new PainelAuthorizationValidator();

        $titular = makeUsuarioPainel(PerfilEnum::PARTICIPANTE->value, [
            ['sigla' => 'PPIMA', 'nome' => 'Procuradoria', 'atribuicoes' => [Atribuicao::GESTOR->value]],
        ]);
        $substituto = makeUsuarioPainel(PerfilEnum::UNIDADE->value, [
            ['sigla' => 'PPIMA', 'nome' => 'Procuradoria', 'atribuicoes' => [Atribuicao::GESTOR_SUBSTITUTO->value]],
        ]);
        $delegado = makeUsuarioPainel(PerfilEnum::COLABORADOR->value, [
            ['sigla' => 'PPIMA', 'nome' => 'Procuradoria', 'atribuicoes' => [Atribuicao::DELEGADO->value]],
        ]);

        $validator->validar($titular);
        $validator->validar($substituto);
        $validator->validar($delegado);
        expect(true)->toBeTrue();
    });

    test('permite acesso para integrante da PGAAE ou da Comissão de Planejamento (CP)', function () {
        $validator = new PainelAuthorizationValidator();

        $pgaae = makeUsuarioPainel(PerfilEnum::COLABORADOR->value, [
            ['sigla' => 'PGAAE', 'nome' => 'Assuntos Estratégicos', 'atribuicoes' => [Atribuicao::COLABORADOR->value]],
        ]);
        $cp = makeUsuarioPainel(PerfilEnum::COLABORADOR->value, [
            ['sigla' => 'CP', 'nome' => 'Comissão de Planejamento', 'atribuicoes' => [Atribuicao::COLABORADOR->value]],
        ]);

        $validator->validar($pgaae);
        $validator->validar($cp);
        expect(true)->toBeTrue();
    });

    test('bloqueia usuário fora de PGAAE/CP sem atribuição de gestor mesmo sendo admin/desenvolvedor ou nível Unidade', function () {
        $validator = new PainelAuthorizationValidator();

        $devExterno = makeUsuarioPainel(PerfilEnum::DESENVOLVEDOR->value, [
            ['sigla' => 'PGE-MA', 'nome' => 'Sede', 'atribuicoes' => [Atribuicao::LOTADO->value]],
        ], isAdmin: 1);

        expect(fn () => $validator->validar($devExterno))
            ->toThrow(ForbiddenException::class, 'Usuário não possui acesso aos Painéis Gerenciais.');

        $unidadeSemGestao = makeUsuarioPainel(PerfilEnum::UNIDADE->value, [
            ['sigla' => 'ASCOM', 'nome' => 'Assessoria', 'atribuicoes' => [Atribuicao::LOTADO->value]],
        ]);

        expect(fn () => $validator->validar($unidadeSemGestao))
            ->toThrow(ForbiddenException::class, 'Usuário não possui acesso aos Painéis Gerenciais.');
    });
});
