<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Vincula de forma idempotente as ações mitigadoras do Plano de Ação Estratégico 2027–2030
 * (planos_entregas_entregas) e seus KRs (planejamentos_objetivos) aos 32 Riscos Institucionais (R-01 a R-32),
 * registrando o grau de mitigação (Integralmente / Parcialmente) em riscos_entregas e riscos_objetivos.
 */
class RiscosAcoesMitigadorasSeeder extends Seeder
{
    public function run(): void
    {
        $jsonPath = database_path('seeders/data/riscos_acoes_mitigadoras_2027_2030.json');
        if (!is_file($jsonPath)) {
            throw new RuntimeException("Dataset de ações mitigadoras não encontrado em {$jsonPath}.");
        }

        $registros = json_decode((string) file_get_contents($jsonPath), true);
        if (!is_array($registros)) {
            throw new RuntimeException('JSON de ações mitigadoras inválido.');
        }

        $db = DB::connection('tenant');
        $now = now();

        $riscosPorCodigo = $db->table('riscos')
            ->whereNull('deleted_at')
            ->pluck('id', 'codigo')
            ->all();

        $entregas = $db->table('planos_entregas_entregas as pee')
            ->join('planos_entregas as pe', 'pe.id', '=', 'pee.plano_entrega_id')
            ->whereNull('pee.deleted_at')
            ->whereNull('pe.deleted_at')
            ->whereIn('pe.status', ['ATIVO', 'HOMOLOGANDO', 'CONCLUIDO', 'PLANEJANDO'])
            ->get(['pee.id', 'pee.descricao']);

        $entregasPorNorm = [];
        foreach ($entregas as $en) {
            $entregasPorNorm[$this->normalizar((string) $en->descricao)][] = (string) $en->id;
        }

        $krs = $db->table('planejamentos_objetivos')
            ->whereNull('deleted_at')
            ->get(['id', 'nome']);

        $krPorCodigo = [];
        foreach ($krs as $kr) {
            if (preg_match('/\[([A-Z0-9\.]+)\]/', (string) $kr->nome, $m)) {
                $krPorCodigo[$m[1]] = (string) $kr->id;
            }
        }

        $entregasVinculadas = 0;
        $objetivosVinculados = 0;
        $paresEntregaProcessados = [];
        $paresObjetivoProcessados = [];

        foreach ($registros as $item) {
            $acaoNorm = $this->normalizar((string) ($item['acao'] ?? ''));
            $krCodigo = (string) ($item['kr_codigo'] ?? '');
            $grau = (string) ($item['grau'] ?? 'Integralmente');
            $riscosCodigos = (array) ($item['riscos'] ?? []);

            $entregaIds = $entregasPorNorm[$acaoNorm] ?? [];
            $krId = $krPorCodigo[$krCodigo] ?? null;

            foreach ($riscosCodigos as $rCod) {
                $riscoId = $riscosPorCodigo[$rCod] ?? null;
                if (!$riscoId) {
                    continue;
                }

                foreach ($entregaIds as $entregaId) {
                    $pairKey = "{$riscoId}|{$entregaId}";
                    if (isset($paresEntregaProcessados[$pairKey])) {
                        continue;
                    }
                    $paresEntregaProcessados[$pairKey] = true;

                    $existente = $db->table('riscos_entregas')
                        ->where('risco_id', $riscoId)
                        ->where('plano_entrega_entrega_id', $entregaId)
                        ->first();

                    $obs = "Mitigação ({$grau}) — Plano de Ação Estratégico 2027–2030";
                    if ($existente) {
                        $db->table('riscos_entregas')
                            ->where('id', $existente->id)
                            ->update([
                                'papel' => 'ACAO_PLANEJADA',
                                'categoria_medida' => $grau,
                                'observacao' => $obs,
                                'deleted_at' => null,
                                'updated_at' => $now,
                            ]);
                    } else {
                        $db->table('riscos_entregas')->insert([
                            'id' => (string) Str::uuid(),
                            'risco_id' => $riscoId,
                            'plano_entrega_entrega_id' => $entregaId,
                            'papel' => 'ACAO_PLANEJADA',
                            'categoria_medida' => $grau,
                            'observacao' => $obs,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                    $entregasVinculadas++;
                }

                if ($krId) {
                    $objKey = "{$riscoId}|{$krId}";
                    if (isset($paresObjetivoProcessados[$objKey])) {
                        continue;
                    }
                    $paresObjetivoProcessados[$objKey] = true;

                    $existenteObj = $db->table('riscos_objetivos')
                        ->where('risco_id', $riscoId)
                        ->where('planejamento_objetivo_id', $krId)
                        ->first();

                    $obsObj = "KR diretamente mitigador ({$grau}) — Plano de Ação Estratégico 2027–2030";
                    if ($existenteObj) {
                        $db->table('riscos_objetivos')
                            ->where('id', $existenteObj->id)
                            ->update([
                                'tipo_vinculo' => 'MITIGACAO_KR',
                                'observacao' => $obsObj,
                                'deleted_at' => null,
                                'updated_at' => $now,
                            ]);
                    } else {
                        $db->table('riscos_objetivos')->insert([
                            'id' => (string) Str::uuid(),
                            'risco_id' => $riscoId,
                            'planejamento_objetivo_id' => $krId,
                            'tipo_vinculo' => 'MITIGACAO_KR',
                            'observacao' => $obsObj,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                    $objetivosVinculados++;
                }
            }
        }

        if ($this->command) {
            $this->command->info("RiscosAcoesMitigadorasSeeder: {$entregasVinculadas} vínculo(s) em riscos_entregas e {$objetivosVinculados} vínculo(s) em riscos_objetivos sincronizados.");
        }
    }

    private function normalizar(string $texto): string
    {
        $texto = str_replace(["\u{00AD}", "\u{2013}", "\u{2014}", '‐', '‑', '–', '—'], '-', $texto);
        $texto = (string) preg_replace('/\s*-\s*/u', '-', $texto);
        $texto = mb_strtolower($texto, 'UTF-8');
        $texto = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $texto);
        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }
}
