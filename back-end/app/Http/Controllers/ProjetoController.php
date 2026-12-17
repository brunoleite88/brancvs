<?php

namespace App\Http\Controllers;

use App\Models\Projeto;
use App\Models\ProjetoTarefa;
use App\Services\ProjetoService;
use Illuminate\Http\Request;
use App\Http\Controllers\ControllerBase;
use App\Exceptions\ServerException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProjetoController extends ControllerBase {
    public function checkPermissions($action, $request, $service, $unidade, $usuario) {
        switch ($action) {
            case 'STORE':
                $isUpdate = !empty($request->input('entity.id')) || !empty($request->input('id'));
                if ($isUpdate) {
                    if (!$usuario->hasPermissionTo('MOD_PROJ_EDT')) throw new ServerException("CapacidadeStore", "Edição não realizada");
                } else {
                    if (!$usuario->hasPermissionTo('MOD_PROJ_INCL')) throw new ServerException("CapacidadeStore", "Inserção não realizada");
                }
                break;
            case 'EDIT':
                if (!$usuario->hasPermissionTo('MOD_PROJ_EDT')) throw new ServerException("CapacidadeStore", "Edição não realizada");
                break;
            case 'DESTROY':
                if (!$usuario->hasPermissionTo('MOD_PROJ_EXCL')) throw new ServerException("CapacidadeStore", "Exclusão não realizada");
                break;
        }
    }

    public function listarMarcos(string $id)
    {
        $marcos = DB::connection('tenant')->table('projetos_tarefas')
            ->where('projeto_id', $id)
            ->whereNull('deleted_at')
            ->orderBy('indice')
            ->orderBy('data_fim')
            ->get()
            ->map(function ($t) {
                return [
                    'id' => $t->id,
                    'indice' => (int) $t->indice,
                    'nome' => (string) $t->nome,
                    'descricao' => (string) ($t->descricao ?? ''),
                    'data_inicio' => $t->data_inicio ? substr((string) $t->data_inicio, 0, 10) : null,
                    'data_fim' => $t->data_fim ? substr((string) $t->data_fim, 0, 10) : null,
                    'progresso' => round((float) $t->progresso, 1),
                    'status' => (string) $t->status,
                    'inicio_marco' => (bool) $t->inicio_marco,
                    'termino_marco' => (bool) $t->termino_marco,
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'marcos' => $marcos,
        ]);
    }

    public function salvarMarco(Request $request, string $id)
    {
        $usuario = Auth::user();
        if (!$usuario || !$usuario->hasPermissionTo('MOD_PROJ_EDT')) {
            return response()->json(['error' => 'Usuário sem permissão para editar marcos do projeto.'], 403);
        }

        $projetoExiste = DB::connection('tenant')->table('projetos')
            ->where('id', $id)
            ->whereNull('deleted_at')
            ->exists();

        if (!$projetoExiste) {
            return response()->json(['error' => 'Projeto não encontrado.'], 404);
        }

        $dados = $request->validate([
            'id' => ['nullable', 'string', 'max:36'],
            'nome' => ['required', 'string', 'max:250'],
            'descricao' => ['nullable', 'string', 'max:255'],
            'data_inicio' => ['nullable', 'date'],
            'data_fim' => ['required', 'date'],
            'progresso' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'status' => ['nullable', 'in:PLANEJADO,INICIADO,CONCLUIDO,FALHO,SUSPENSO,CANCELADO,AGUARDANDO'],
        ]);

        $now = now();
        $progresso = isset($dados['progresso']) ? round((float) $dados['progresso'], 2) : 0.0;
        $status = $dados['status'] ?? ($progresso >= 100 ? 'CONCLUIDO' : ($progresso > 0 ? 'INICIADO' : 'PLANEJADO'));
        if ($status === 'CONCLUIDO' && $progresso < 100) {
            $progresso = 100.0;
        }

        $dataInicio = !empty($dados['data_inicio']) ? ($dados['data_inicio'] . ' 00:00:00') : ($dados['data_fim'] . ' 00:00:00');
        $dataFim = $dados['data_fim'] . ' 23:59:59';
        $marcoId = !empty($dados['id']) ? $dados['id'] : null;

        if ($marcoId) {
            DB::connection('tenant')->table('projetos_tarefas')
                ->where('id', $marcoId)
                ->where('projeto_id', $id)
                ->whereNull('deleted_at')
                ->update([
                    'nome' => trim($dados['nome']),
                    'descricao' => trim((string) ($dados['descricao'] ?? '')),
                    'data_inicio' => $dataInicio,
                    'data_fim' => $dataFim,
                    'progresso' => $progresso,
                    'status' => $status,
                    'termino_marco' => 1,
                    'updated_at' => $now,
                ]);
        } else {
            $proximoIndice = ((int) DB::connection('tenant')->table('projetos_tarefas')
                ->where('projeto_id', $id)
                ->whereNull('deleted_at')
                ->max('indice')) + 1;

            $marcoId = (string) Str::uuid();

            DB::connection('tenant')->table('projetos_tarefas')->insert([
                'id' => $marcoId,
                'projeto_id' => $id,
                'usuario_id' => $usuario->id,
                'indice' => $proximoIndice,
                'path' => (string) $proximoIndice,
                'nome' => trim($dados['nome']),
                'descricao' => trim((string) ($dados['descricao'] ?? '')),
                'data_inicio' => $dataInicio,
                'data_fim' => $dataFim,
                'duracao' => 0,
                'progresso' => $progresso,
                'inicio_marco' => 0,
                'termino_marco' => 1,
                'tem_filhos' => 0,
                'agrupador' => 0,
                'soma_progresso_filhos' => 0,
                'status' => $status,
                'contraido' => 0,
                'custo' => 0,
                'calcula_intervalo' => 0,
                'aloca_proprios_recursos' => 0,
                'soma_recusos_alocados_filhos' => 0,
                'custos_proprios' => 0,
                'soma_custos_filhos' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $mediaProjeto = $this->recalcularProgressoProjeto($id);

        return response()->json([
            'success' => true,
            'marco_id' => $marcoId,
            'projeto_progresso' => $mediaProjeto,
        ]);
    }

    public function excluirMarco(string $id, string $marcoId)
    {
        $usuario = Auth::user();
        if (!$usuario || !$usuario->hasPermissionTo('MOD_PROJ_EDT')) {
            return response()->json(['error' => 'Usuário sem permissão para excluir marcos do projeto.'], 403);
        }

        DB::connection('tenant')->table('projetos_tarefas')
            ->where('id', $marcoId)
            ->where('projeto_id', $id)
            ->whereNull('deleted_at')
            ->update([
                'deleted_at' => now(),
                'updated_at' => now(),
            ]);

        $mediaProjeto = $this->recalcularProgressoProjeto($id);

        return response()->json([
            'success' => true,
            'projeto_progresso' => $mediaProjeto,
        ]);
    }

    private function recalcularProgressoProjeto(string $projetoId): float
    {
        $media = DB::connection('tenant')->table('projetos_tarefas')
            ->where('projeto_id', $projetoId)
            ->whereNull('deleted_at')
            ->avg('progresso');

        $progresso = $media !== null ? round((float) $media, 2) : 0.0;

        DB::connection('tenant')->table('projetos')
            ->where('id', $projetoId)
            ->update([
                'progresso' => $progresso,
                'updated_at' => now(),
            ]);

        return $progresso;
    }
}
