<?php

declare(strict_types=1);

namespace App\V2\Planejamento\JanelaElaboracao;

use App\Exceptions\ServerException;
use App\Exceptions\ValidateException;
use App\Models\Planejamento;
use App\Models\PlanejamentoJanelaElaboracao;
use App\Models\PlanoEntrega;
use App\Models\Usuario;
use App\V2\PlanoEntrega\Comissao\ComissaoAuthorization;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PlanejamentoJanelaService
{
    public function __construct(
        private readonly ComissaoAuthorization $authorization,
    ) {}

    public function listar(array $filtros = []): array
    {
        $query = PlanejamentoJanelaElaboracao::query()
            ->with(['planejamento:id,nome,data_inicio,data_fim', 'criador:id,nome'])
            ->whereNull('deleted_at')
            ->orderByDesc('data_inicio_elaboracao');

        if (!empty($filtros['planejamento_id'])) {
            $query->where('planejamento_id', $filtros['planejamento_id']);
        }

        if (!empty($filtros['status'])) {
            $query->where('status', $filtros['status']);
        }

        if (!empty($filtros['somente_abertas'])) {
            $query->whereIn('status', ['ABERTA', 'EM_ANALISE']);
        }

        $janelas = $query->get();

        $contagensPorJanela = PlanoEntrega::query()
            ->whereIn('janela_elaboracao_id', $janelas->pluck('id'))
            ->whereNull('deleted_at')
            ->select('janela_elaboracao_id', 'status', DB::raw('COUNT(*) as total'))
            ->groupBy('janela_elaboracao_id', 'status')
            ->get()
            ->groupBy('janela_elaboracao_id');

        return $janelas->map(function (PlanejamentoJanelaElaboracao $janela) use ($contagensPorJanela) {
            $stats = ['INCLUIDO' => 0, 'HOMOLOGANDO' => 0, 'ATIVO' => 0, 'TOTAL' => 0];
            foreach ($contagensPorJanela->get($janela->id, collect()) as $row) {
                $stats[$row->status] = ($stats[$row->status] ?? 0) + (int) $row->total;
                $stats['TOTAL'] += (int) $row->total;
            }

            return [
                'id' => $janela->id,
                'planejamento_id' => $janela->planejamento_id,
                'planejamento_nome' => $janela->planejamento?->nome,
                'titulo' => $janela->titulo,
                'data_inicio_elaboracao' => $janela->data_inicio_elaboracao?->toIso8601String(),
                'data_fim_elaboracao' => $janela->data_fim_elaboracao?->toIso8601String(),
                'data_fim_validacao' => $janela->data_fim_validacao?->toIso8601String(),
                'prazo_correcao_ressalvas' => $janela->prazo_correcao_ressalvas?->toIso8601String(),
                'status' => $janela->status,
                'exige_validacao_comissao' => (bool) $janela->exige_validacao_comissao,
                'permite_excecao' => (bool) $janela->permite_excecao,
                'permite_elaboracao_agora' => $janela->permiteElaboracaoEm(),
                'permite_correcao_agora' => $janela->permiteCorrecaoEm(),
                'observacoes' => $janela->observacoes,
                'criado_por_nome' => $janela->criador?->nome,
                'resumo_planos' => $stats,
            ];
        })->values()->all();
    }

    public function ativasPorPlanejamento(string $planejamentoId): array
    {
        $planejamento = Planejamento::find($planejamentoId);
        if (!$planejamento) {
            throw new ValidateException('Planejamento estratégico não encontrado.', 404);
        }

        $janelas = $this->listar(['planejamento_id' => $planejamentoId]);
        $aberta = collect($janelas)->first(fn(array $j) => $j['permite_elaboracao_agora'] === true);
        $correcao = collect($janelas)->first(fn(array $j) => $j['permite_correcao_agora'] === true);

        return [
            'planejamento' => [
                'id' => $planejamento->id,
                'nome' => $planejamento->nome,
                'data_inicio' => $planejamento->data_inicio,
                'data_fim' => $planejamento->data_fim,
            ],
            'possui_janelas_configuradas' => count($janelas) > 0,
            'janela_aberta' => $aberta,
            'janela_correcao' => $correcao,
            'janelas' => $janelas,
        ];
    }

    public function salvar(array $dados, Usuario $usuario, ?string $id = null): array
    {
        $planejamento = Planejamento::find($dados['planejamento_id'] ?? null);
        if (!$planejamento) {
            throw new ValidateException('Planejamento estratégico informado não foi encontrado.', 422);
        }

        $inicio = Carbon::parse($dados['data_inicio_elaboracao']);
        $fim = Carbon::parse($dados['data_fim_elaboracao']);
        if ($fim->lt($inicio)) {
            throw new ValidateException('A data de fim da elaboração não pode ser anterior ao início.', 422);
        }

        $fimValidacao = !empty($dados['data_fim_validacao']) ? Carbon::parse($dados['data_fim_validacao']) : null;
        if ($fimValidacao && $fimValidacao->lt($inicio)) {
            throw new ValidateException('A data limite de validação não pode ser anterior ao início da elaboração.', 422);
        }

        $prazoCorrecao = !empty($dados['prazo_correcao_ressalvas']) ? Carbon::parse($dados['prazo_correcao_ressalvas']) : null;
        if ($prazoCorrecao && $prazoCorrecao->lt($fim)) {
            throw new ValidateException('O prazo de correção de ressalvas deve ser igual ou posterior ao fim da elaboração.', 422);
        }

        $status = (string) ($dados['status'] ?? 'RASCUNHO');
        if ($status === 'ABERTA') {
            $outraAberta = PlanejamentoJanelaElaboracao::query()
                ->where('planejamento_id', $planejamento->id)
                ->where('status', 'ABERTA')
                ->whereNull('deleted_at')
                ->when($id, fn($q) => $q->where('id', '!=', $id))
                ->exists();
            if ($outraAberta) {
                throw new ValidateException('Já existe outra janela ABERTA para este planejamento estratégico. Encerre ou passe-a para Em Análise antes de abrir uma nova.', 422);
            }
        }

        $janela = $id ? PlanejamentoJanelaElaboracao::findOrFail($id) : new PlanejamentoJanelaElaboracao();
        $janela->fill([
            'planejamento_id' => $planejamento->id,
            'titulo' => trim((string) $dados['titulo']),
            'data_inicio_elaboracao' => $inicio,
            'data_fim_elaboracao' => $fim,
            'data_fim_validacao' => $fimValidacao,
            'prazo_correcao_ressalvas' => $prazoCorrecao,
            'status' => $status,
            'exige_validacao_comissao' => array_key_exists('exige_validacao_comissao', $dados) ? (bool) $dados['exige_validacao_comissao'] : true,
            'permite_excecao' => array_key_exists('permite_excecao', $dados) ? (bool) $dados['permite_excecao'] : false,
            'observacoes' => $dados['observacoes'] ?? null,
        ]);

        if (!$id) {
            $janela->criado_por_id = $usuario->id;
        }
        $janela->save();

        return $this->listar(['planejamento_id' => $planejamento->id]);
    }

    public function excluir(string $id): bool
    {
        $janela = PlanejamentoJanelaElaboracao::findOrFail($id);
        $vinculos = PlanoEntrega::where('janela_elaboracao_id', $janela->id)->whereNull('deleted_at')->count();
        if ($vinculos > 0) {
            throw new ServerException('JanelaElaboracaoEmUso', "Não é possível excluir esta janela porque existem {$vinculos} plano(s) setorial(is) vinculados a ela. Altere o status para ENCERRADA.");
        }

        return (bool) $janela->delete();
    }
}
