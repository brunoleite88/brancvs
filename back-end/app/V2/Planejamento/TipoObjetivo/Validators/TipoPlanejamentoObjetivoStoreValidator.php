<?php

declare(strict_types=1);

namespace App\V2\Planejamento\TipoObjetivo\Validators;

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\TipoPlanejamentoObjetivo;
use App\Repository\TipoPlanejamentoObjetivoRepository;
use App\Repository\UsuarioRepository;
use App\Support\UnidadeVinculoChecker;

class TipoPlanejamentoObjetivoStoreValidator
{
    public function __construct(
        private readonly TipoPlanejamentoObjetivoRepository $repository,
        private readonly UsuarioRepository $usuarioRepository,
    ) {}

    public function validarExistencia(string $id): TipoPlanejamentoObjetivo
    {
        $tipoObjetivo = $this->repository->findById($id);

        if ($tipoObjetivo === null) {
            throw new NotFoundException('Tipo de objetivo não encontrado.');
        }

        return $tipoObjetivo;
    }

    public function validar(string $usuarioLogadoId): void
    {
        $usuario = $this->usuarioRepository->findByIdComAreasTrabalho($usuarioLogadoId)
            ?? $this->usuarioRepository->findById($usuarioLogadoId);

        if (UnidadeVinculoChecker::pertenceComissaoPlanejamento($usuario)) {
            return;
        }

        throw new ForbiddenException('Apenas integrantes da unidade Comissão de Planejamento (CP) podem gerenciar tipos de objetivo.');
    }
}
