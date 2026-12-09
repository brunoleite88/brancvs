<?php

declare(strict_types=1);

namespace App\V2\Corregedoria;

use App\Models\Usuario;
use App\Support\AuthenticatedUsuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class CorregedoriaAuthorization
{
    public const MSG_VISUALIZACAO_NEGADA = 'Acesso ao módulo Corregedoria restrito a integrantes da unidade Corregedoria-Geral (CG) e administradores/desenvolvedores.';
    public const MSG_EDICAO_NEGADA = 'Apenas integrantes da unidade Corregedoria-Geral (CG) podem homologar ou solicitar retificação de relatórios.';

    public function exigirVisualizacaoPainel(): Usuario
    {
        $usuario = $this->usuarioAtual();
        if (!$this->podeVisualizarPainel($usuario)) {
            throw new AccessDeniedHttpException(self::MSG_VISUALIZACAO_NEGADA);
        }

        return $usuario;
    }

    public function exigirEdicaoPainel(): Usuario
    {
        $usuario = $this->usuarioAtual();
        if (!$this->podeEditarPainel($usuario)) {
            throw new AccessDeniedHttpException(self::MSG_EDICAO_NEGADA);
        }

        return $usuario;
    }

    public function podeVisualizarPainel(?Usuario $usuario): bool
    {
        if ($usuario === null) {
            return false;
        }

        return $this->isAdminOuDesenvolvedor($usuario) || $this->pertenceCorregedoria($usuario);
    }

    public function podeVisualizarPainelPorId(string $usuarioId): bool
    {
        $usuario = Usuario::with('perfil')->find($usuarioId);
        return $this->podeVisualizarPainel($usuario);
    }

    public function podeEditarPainel(?Usuario $usuario): bool
    {
        if ($usuario === null) {
            return false;
        }

        return $this->pertenceCorregedoria($usuario);
    }

    public function isAdminOuDesenvolvedor(Usuario $usuario): bool
    {
        if ((int) ($usuario->is_admin ?? 0) === 1) {
            return true;
        }

        $nivel = $usuario->perfil?->nivel;
        if ($nivel === null && !empty($usuario->perfil_id)) {
            $nivel = DB::table('perfis')->where('id', $usuario->perfil_id)->value('nivel');
        }

        return $nivel !== null && (int) $nivel === 0;
    }

    public function pertenceCorregedoria(Usuario $usuario): bool
    {
        if (!Schema::hasTable('unidades_integrantes') || !Schema::hasTable('unidades')) {
            return false;
        }

        $usuarioIds = [(string) $usuario->id];
        $cpf = trim((string) ($usuario->cpf ?? ''));
        if ($cpf !== '') {
            $idsPorCpf = DB::table('usuarios')
                ->where('cpf', $cpf)
                ->whereNull('deleted_at')
                ->pluck('id')
                ->map(fn ($id) => (string) $id)
                ->all();
            if (!empty($idsPorCpf)) {
                $usuarioIds = array_values(array_unique(array_merge($usuarioIds, $idsPorCpf)));
            }
        }

        $query = DB::table('unidades_integrantes as ui')
            ->join('unidades as un', 'un.id', '=', 'ui.unidade_id')
            ->whereIn('ui.usuario_id', $usuarioIds)
            ->whereNull('ui.deleted_at')
            ->whereNull('un.deleted_at')
            ->where(function ($q) {
                $q->where('un.sigla', 'CG')
                  ->orWhere('un.sigla', 'LIKE', 'CG-%')
                  ->orWhere('un.nome', 'LIKE', '%Corregedoria%');
            });

        if (Schema::hasTable('unidades_integrantes_atribuicoes')) {
            $query->whereExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('unidades_integrantes_atribuicoes as uia')
                    ->whereColumn('uia.unidade_integrante_id', 'ui.id')
                    ->whereNull('uia.deleted_at');
            });
        }

        return $query->exists();
    }

    private function usuarioAtual(): Usuario
    {
        $usuario = AuthenticatedUsuario::logged();
        if ($usuario === null) {
            throw new AccessDeniedHttpException(self::MSG_VISUALIZACAO_NEGADA);
        }

        $usuario->loadMissing('perfil');
        return $usuario;
    }
}
