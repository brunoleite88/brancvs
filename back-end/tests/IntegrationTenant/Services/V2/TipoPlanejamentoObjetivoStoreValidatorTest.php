<?php

namespace Tests\Unit\Services\V2;

use App\Enums\PerfilEnum;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\TipoPlanejamentoObjetivo;
use App\Models\Unidade;
use App\Models\UnidadeIntegrante;
use App\Models\Usuario;
use App\Repository\TipoPlanejamentoObjetivoRepository;
use App\Repository\UsuarioRepository;
use App\V2\Planejamento\TipoObjetivo\Validators\TipoPlanejamentoObjetivoStoreValidator;
use Illuminate\Support\Collection;
use Mockery;

afterEach(function () {
    Mockery::close();
});

describe('TipoPlanejamentoObjetivoStoreValidator::validarExistencia', function () {
    test('retorna TipoPlanejamentoObjetivo quando encontrado', function () {
        $tipoObjetivo = Mockery::mock(TipoPlanejamentoObjetivo::class)->makePartial();

        $repo = Mockery::mock(TipoPlanejamentoObjetivoRepository::class);
        $repo->shouldReceive('findById')->once()->with('tipo-1')->andReturn($tipoObjetivo);

        $usuarioRepo = Mockery::mock(UsuarioRepository::class);

        $validator = new TipoPlanejamentoObjetivoStoreValidator($repo, $usuarioRepo);

        expect($validator->validarExistencia('tipo-1'))->toBe($tipoObjetivo);
    });

    test('lança NotFoundException quando não encontrado', function () {
        $repo = Mockery::mock(TipoPlanejamentoObjetivoRepository::class);
        $repo->shouldReceive('findById')->once()->with('inexistente')->andReturn(null);

        $usuarioRepo = Mockery::mock(UsuarioRepository::class);

        $validator = new TipoPlanejamentoObjetivoStoreValidator($repo, $usuarioRepo);
        $validator->validarExistencia('inexistente');
    })->throws(NotFoundException::class, 'Tipo de objetivo não encontrado.');
});

describe('TipoPlanejamentoObjetivoStoreValidator::validar', function () {
    test('não lança exceção quando usuário pertence à Comissão de Planejamento (CP)', function () {
        $unidade = new Unidade(['id' => 'uni-cp', 'sigla' => 'CP', 'nome' => 'Comissão de Planejamento']);
        $integrante = new UnidadeIntegrante(['id' => 'ui-1', 'unidade_id' => 'uni-cp']);
        $integrante->setRelation('unidade', $unidade);

        $usuario = new Usuario(['id' => 'user-cp']);
        $usuario->setRelation('areasTrabalho', new Collection([$integrante]));

        $repo = Mockery::mock(TipoPlanejamentoObjetivoRepository::class);
        $usuarioRepo = Mockery::mock(UsuarioRepository::class);
        $usuarioRepo->shouldReceive('findByIdComAreasTrabalho')->once()->with('user-cp')->andReturn($usuario);

        $validator = new TipoPlanejamentoObjetivoStoreValidator($repo, $usuarioRepo);
        $validator->validar('user-cp');

        expect(true)->toBeTrue();
    });

    test('lança ForbiddenException quando usuário está fora da CP', function () {
        $unidade = new Unidade(['id' => 'uni-outra', 'sigla' => 'PGE-MA', 'nome' => 'Sede']);
        $integrante = new UnidadeIntegrante(['id' => 'ui-2', 'unidade_id' => 'uni-outra']);
        $integrante->setRelation('unidade', $unidade);

        $usuario = new Usuario(['id' => 'user-fora']);
        $usuario->setRelation('areasTrabalho', new Collection([$integrante]));

        $repo = Mockery::mock(TipoPlanejamentoObjetivoRepository::class);
        $usuarioRepo = Mockery::mock(UsuarioRepository::class);
        $usuarioRepo->shouldReceive('findByIdComAreasTrabalho')->once()->with('user-fora')->andReturn($usuario);

        $validator = new TipoPlanejamentoObjetivoStoreValidator($repo, $usuarioRepo);
        $validator->validar('user-fora');
    })->throws(ForbiddenException::class, 'Apenas integrantes da unidade Comissão de Planejamento (CP) podem gerenciar tipos de objetivo.');
});
