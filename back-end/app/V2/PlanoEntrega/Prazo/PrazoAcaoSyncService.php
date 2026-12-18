<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Prazo;

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaProgresso;
use App\Models\Usuario;
use App\V2\PlanoEntrega\Execucao\ProgressoEntregaHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fonte única da verdade para sincronização de prazos de ações setoriais (entregas).
 *
 * Funciona de forma idêntica para:
 *  - Base atual 2027–2030 (mantendo `planos_entregas_entregas` e `sgpe_iniciativas` em sincronia);
 *  - Novos planejamentos criados manualmente no SIGMA (onde não existe `sgpe_iniciativas`).
 *
 * Nunca altera `progresso_realizado`, `realizado`, `responsavel_id` ou vínculos operacionais.
 */
class PrazoAcaoSyncService
{
    public const HORIZONTE_PADRAO_DATA = '2030-12-31';

    private const MESES_PT = [
        'janeiro' => 1, 'jan' => 1,
        'fevereiro' => 2, 'fev' => 2,
        'março' => 3, 'marco' => 3, 'mar' => 3,
        'abril' => 4, 'abr' => 4,
        'maio' => 5, 'mai' => 5,
        'junho' => 6, 'jun' => 6,
        'julho' => 7, 'jul' => 7,
        'agosto' => 8, 'ago' => 8,
        'setembro' => 9, 'set' => 9,
        'outubro' => 10, 'out' => 10,
        'novembro' => 11, 'nov' => 11,
        'dezembro' => 12, 'dez' => 12,
    ];

    /**
     * Deriva uma data-alvo estruturada (data_fim) a partir de uma expressão textual de prazo.
     */
    public static function resolverDataFimDoTexto(
        ?string $prazoTexto,
        ?Carbon $dataInicioCiclo = null,
        ?Carbon $dataFimPadraoCiclo = null,
    ): Carbon {
        $teto = ($dataFimPadraoCiclo ? $dataFimPadraoCiclo->copy() : Carbon::create(2030, 12, 31))->endOfDay();
        $inicioBase = ($dataInicioCiclo ? $dataInicioCiclo->copy() : Carbon::create(2027, 1, 1))->startOfDay();

        $texto = trim((string) $prazoTexto);
        if ($texto === '') {
            return $teto;
        }

        // Em textos compostos (ex: "Até mai/2027 (60 dias após lançamento) ...; manutenção mensal até 2030"),
        // analisa primeiro o marco inicial (1º segmento antes de ';') para capturar a 1ª entrega exigível.
        $segmentos = array_values(array_filter(
            array_map('trim', explode(';', $texto)),
            static fn (string $s): bool => $s !== ''
        ));
        $primeiro = $segmentos[0] ?? $texto;

        foreach ([$primeiro, $texto] as $candidato) {
            $resolvido = self::extrairDataExplicita($candidato, $inicioBase);
            if ($resolvido !== null) {
                return $resolvido;
            }
        }

        // Sem data/mês/trimestre/dias explícitos: verificar ano limite ("Até 2028", "Final de 2027", "Ciclo anual até 2029")
        $lower = mb_strtolower($texto);
        if (preg_match_all('/\b(20\d{2})\b/', $lower, $matches) && !empty($matches[1])) {
            $anos = array_map('intval', $matches[1]);
            // Se houver "até AAAA" ou "final de AAAA" explícito, prioriza o maior ano mencionado no horizonte
            $anoAlvo = max($anos);
            if ($anoAlvo >= 2025 && $anoAlvo <= 2050) {
                return Carbon::create($anoAlvo, 12, 31)->endOfDay();
            }
        }

        return $teto;
    }

    /**
     * Extrai prazo textual atual da entrega (priorizando etiqueta `prazo`, depois `descricao_meta`, depois `data_fim`).
     */
    public static function extrairPrazoTextoEntrega(PlanoEntregaEntrega $entrega): string
    {
        $etiquetas = self::normalizarEtiquetas($entrega->etiquetas);
        foreach ($etiquetas as $tag) {
            if (($tag['key'] ?? null) === 'prazo') {
                $val = trim((string) ($tag['value'] ?? ''));
                if ($val !== '') {
                    return $val;
                }
            }
        }

        $meta = trim((string) ($entrega->descricao_meta ?? ''));
        if ($meta !== '' && preg_match('/(?:^|\|\s*)Prazo\s*:\s*([^|]+)/iu', $meta, $m)) {
            $val = trim($m[1]);
            if ($val !== '') {
                return $val;
            }
        }

        if ($entrega->data_fim) {
            try {
                return Carbon::parse($entrega->data_fim)->format('d/m/Y');
            } catch (\Throwable) {
                return '';
            }
        }

        return '';
    }

    /**
     * Atualiza o segmento `Prazo: ...` dentro de `descricao_meta`, preservando Papel, Coexecutores, SEI e texto livre.
     */
    public static function atualizarSegmentoPrazoDescricaoMeta(?string $descricaoMetaAtual, string $novoPrazoTexto): string
    {
        $novoPrazoLimpo = trim(str_replace('|', ' - ', $novoPrazoTexto));
        $atual = trim((string) $descricaoMetaAtual);

        if ($novoPrazoLimpo === '') {
            return $atual;
        }

        if ($atual === '') {
            return "Prazo: {$novoPrazoLimpo}";
        }

        if (preg_match('/(?:^|\|\s*)Prazo\s*:/iu', $atual)) {
            $partes = array_map('trim', explode('|', $atual));
            $substituido = false;
            foreach ($partes as $idx => $parte) {
                if (preg_match('/^Prazo\s*:/iu', $parte)) {
                    $partes[$idx] = "Prazo: {$novoPrazoLimpo}";
                    $substituido = true;
                    break;
                }
            }
            if ($substituido) {
                return implode(' | ', array_filter($partes, static fn (string $p): bool => $p !== ''));
            }
        }

        return "Prazo: {$novoPrazoLimpo} | {$atual}";
    }

    /**
     * Atualiza (ou insere) a etiqueta `key = "prazo"` preservando todas as demais etiquetas e deduplicando `prazo`.
     *
     * @param  mixed  $etiquetasAtuais
     * @return array<int, array<string, mixed>>
     */
    public static function atualizarEtiquetaPrazo(mixed $etiquetasAtuais, string $novoPrazoTexto): array
    {
        $lista = self::normalizarEtiquetas($etiquetasAtuais);
        $novoPrazoLimpo = trim($novoPrazoTexto);
        if ($novoPrazoLimpo === '') {
            return $lista;
        }

        $resultado = [];
        $substituido = false;
        foreach ($lista as $tag) {
            if (($tag['key'] ?? null) === 'prazo') {
                if (!$substituido) {
                    $tag['value'] = $novoPrazoLimpo;
                    $resultado[] = $tag;
                    $substituido = true;
                }
                continue;
            }
            $resultado[] = $tag;
        }

        if (!$substituido) {
            $resultado[] = [
                'key' => 'prazo',
                'value' => $novoPrazoLimpo,
                'icon' => 'bi bi-clock',
                'color' => '#334155',
            ];
        }

        return $resultado;
    }

    /** @return array<int, array<string, mixed>> */
    private static function normalizarEtiquetas(mixed $raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if ($raw instanceof \Illuminate\Support\Collection) {
            $raw = $raw->all();
        }
        if (!is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $item) {
            if (is_object($item)) {
                $out[] = (array) $item;
            } elseif (is_array($item)) {
                $out[] = $item;
            }
        }

        return $out;
    }

    /**
     * Sincroniza atomicamente o prazo de uma entrega em:
     *  1. planos_entregas_entregas.data_fim
     *  2. planos_entregas_entregas.descricao_meta (trecho Prazo: ...)
     *  3. planos_entregas_entregas.etiquetas (key = "prazo")
     *  4. sgpe_iniciativas.prazo (somente se existir correspondência)
     *  5. Opcionalmente registra trilha de auditoria em planos_entregas_entregas_progressos sem alterar progresso.
     *
     * @return array{
     *   entrega_id: string,
     *   prazo_anterior: string,
     *   prazo_texto: string,
     *   data_fim_anterior: ?string,
     *   data_fim: string,
     *   sgpe_iniciativas_atualizadas: int,
     *   alterado: bool,
     * }
     */
    public function sincronizarPrazoEntrega(
        PlanoEntregaEntrega $entrega,
        ?string $prazoTexto = null,
        ?string $dataFimExplicita = null,
        ?Usuario $usuario = null,
        ?string $justificativa = null,
        ?string $processoSei = null,
        bool $registrarAuditoria = false,
    ): array {
        $entrega->loadMissing(['planoEntrega:id,unidade_id,data_inicio,data_fim', 'planoEntrega.unidade:id,sigla', 'unidade:id,sigla']);

        $prazoAnterior = self::extrairPrazoTextoEntrega($entrega);
        $dataFimAnterior = $entrega->data_fim ? Carbon::parse($entrega->data_fim)->format('Y-m-d') : null;

        $inicioCiclo = $entrega->data_inicio
            ? Carbon::parse($entrega->data_inicio)
            : ($entrega->planoEntrega?->data_inicio ? Carbon::parse($entrega->planoEntrega->data_inicio) : Carbon::create(2027, 1, 1));
        $tetoCiclo = $entrega->planoEntrega?->data_fim
            ? Carbon::parse($entrega->planoEntrega->data_fim)
            : Carbon::create(2030, 12, 31);

        $prazoLimpo = trim((string) ($prazoTexto ?? ''));
        $dataFimCarbon = null;

        if ($dataFimExplicita !== null && trim($dataFimExplicita) !== '') {
            $dataFimCarbon = Carbon::parse($dataFimExplicita)->endOfDay();
            if ($prazoLimpo === '') {
                $prazoLimpo = $dataFimCarbon->format('d/m/Y');
            }
        } elseif ($prazoLimpo !== '') {
            $dataFimCarbon = self::resolverDataFimDoTexto($prazoLimpo, $inicioCiclo, $tetoCiclo);
        } elseif ($entrega->data_fim) {
            $dataFimCarbon = Carbon::parse($entrega->data_fim)->endOfDay();
            $prazoLimpo = $dataFimCarbon->format('d/m/Y');
        } else {
            $dataFimCarbon = $tetoCiclo->copy()->endOfDay();
            $prazoLimpo = $dataFimCarbon->format('d/m/Y');
        }

        $novaDescricaoMeta = self::atualizarSegmentoPrazoDescricaoMeta($entrega->descricao_meta, $prazoLimpo);
        $novasEtiquetas = self::atualizarEtiquetaPrazo($entrega->etiquetas, $prazoLimpo);
        $dataFimIso = $dataFimCarbon->format('Y-m-d');

        $alterado = ($prazoAnterior !== $prazoLimpo)
            || ($dataFimAnterior !== $dataFimIso)
            || ((string) ($entrega->descricao_meta ?? '') !== $novaDescricaoMeta);

        $sgpeAtualizadas = 0;

        DB::transaction(function () use (
            $entrega,
            $dataFimCarbon,
            $novaDescricaoMeta,
            $novasEtiquetas,
            $prazoLimpo,
            $prazoAnterior,
            $dataFimAnterior,
            $dataFimIso,
            $usuario,
            $justificativa,
            $processoSei,
            $registrarAuditoria,
            $alterado,
            &$sgpeAtualizadas
        ): void {
            // Atualiza exclusivamente os campos de prazo, preservando 100% do progresso e vínculos
            $entrega->forceFill([
                'data_fim' => $dataFimCarbon->format('Y-m-d H:i:s'),
                'descricao_meta' => $novaDescricaoMeta,
                'etiquetas' => $novasEtiquetas,
            ])->saveQuietly();

            // Sincroniza `sgpe_iniciativas` se existir linha correspondente (base 2027-2030)
            $sgpeAtualizadas = $this->sincronizarSgpeIniciativaSeExistir($entrega, $prazoLimpo);

            // Registra trilha de auditoria no histórico sem alterar progresso_realizado/realizado
            if ($registrarAuditoria && $alterado && $usuario !== null && Schema::hasTable('planos_entregas_entregas_progressos')) {
                $progressoAtual = round((float) ($entrega->progresso_realizado ?? 0), 2);
                $textoAuditoria = sprintf(
                    'Ajuste de prazo sincronizado: "%s" (%s) → "%s" (%s).',
                    $prazoAnterior !== '' ? $prazoAnterior : 'Não informado',
                    $dataFimAnterior ? Carbon::parse($dataFimAnterior)->format('d/m/Y') : '—',
                    $prazoLimpo,
                    Carbon::parse($dataFimIso)->format('d/m/Y')
                );
                $justLimpa = trim((string) ($justificativa ?? ''));
                if ($justLimpa !== '') {
                    $textoAuditoria .= ' Motivo: ' . $justLimpa;
                }

                $dadosProgresso = [
                    'plano_entrega_entrega_id' => $entrega->id,
                    'usuario_id' => $usuario->id,
                    'homologado' => (bool) ($entrega->homologado ?? false),
                    'progresso_esperado' => (float) ($entrega->progresso_esperado ?? 100),
                    'progresso_realizado' => $progressoAtual,
                    'data_inicio' => $entrega->data_inicio,
                    'data_fim' => $dataFimCarbon->format('Y-m-d H:i:s'),
                    'meta' => $entrega->meta,
                    'realizado' => $entrega->realizado,
                    'data_progresso' => now(),
                    'registro_execucao' => $textoAuditoria,
                ];

                if (Schema::hasColumn('planos_entregas_entregas_progressos', 'processo_sei')) {
                    $seiLimpo = trim((string) ($processoSei ?? ''));
                    $dadosProgresso['processo_sei'] = $seiLimpo !== '' ? $seiLimpo : null;
                }
                if (Schema::hasColumn('planos_entregas_entregas_progressos', 'status_execucao')) {
                    $dadosProgresso['status_execucao'] = ProgressoEntregaHelper::normalizarStatusExecucao(null, $progressoAtual);
                }

                PlanoEntregaEntregaProgresso::create($dadosProgresso);
            }
        });

        return [
            'entrega_id' => (string) $entrega->id,
            'prazo_anterior' => $prazoAnterior,
            'prazo_texto' => $prazoLimpo,
            'data_fim_anterior' => $dataFimAnterior,
            'data_fim' => $dataFimIso,
            'sgpe_iniciativas_atualizadas' => $sgpeAtualizadas,
            'alterado' => $alterado,
        ];
    }

    /**
     * Garante consistência de prazo para entregas criadas ou editadas manualmente no SIGMA
     * (incluindo futuros ciclos de planejamento sem tabela SGPE).
     */
    public function garantirConsistenciaEntregaManual(PlanoEntregaEntrega $entrega): void
    {
        $entrega->loadMissing(['planoEntrega:id,unidade_id,data_inicio,data_fim', 'planoEntrega.unidade:id,sigla', 'unidade:id,sigla']);

        $etiquetas = self::normalizarEtiquetas($entrega->etiquetas);
        $prazoTag = null;
        foreach ($etiquetas as $tag) {
            if (($tag['key'] ?? null) === 'prazo') {
                $prazoTag = trim((string) ($tag['value'] ?? ''));
                break;
            }
        }

        $prazoMeta = null;
        $metaAtual = trim((string) ($entrega->descricao_meta ?? ''));
        if ($metaAtual !== '' && preg_match('/(?:^|\|\s*)Prazo\s*:\s*([^|]+)/iu', $metaAtual, $m)) {
            $prazoMeta = trim($m[1]);
        }

        $dataFimCarbon = $entrega->data_fim ? Carbon::parse($entrega->data_fim) : null;
        $dataFimFmt = $dataFimCarbon?->format('d/m/Y');

        // Caso 1: Usuário editou `descricao_meta` com um texto "Prazo: ..." diferente da etiqueta atual
        if ($prazoMeta !== null && $prazoMeta !== '' && $prazoMeta !== $prazoTag) {
            $dataExplicit = $dataFimCarbon && $dataFimCarbon->format('Y-m-d') !== self::HORIZONTE_PADRAO_DATA
                ? $dataFimCarbon->format('Y-m-d')
                : null;
            $this->sincronizarPrazoEntrega($entrega, $prazoMeta, $dataExplicit);
            return;
        }

        // Caso 2: Entrega manual nova ou editada com `data_fim` preenchida, sem etiqueta `prazo` ou com etiqueta em formato dd/mm/yyyy defasado
        if ($dataFimCarbon !== null && $dataFimFmt !== null) {
            $tagEhDataSimples = $prazoTag !== null && (bool) preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $prazoTag);
            if ($prazoTag === null || $prazoTag === '' || ($tagEhDataSimples && $prazoTag !== $dataFimFmt)) {
                $this->sincronizarPrazoEntrega($entrega, $dataFimFmt, $dataFimCarbon->format('Y-m-d'));
                return;
            }
        }

        // Caso 3: Etiqueta `prazo` existe mas `descricao_meta` não tem `Prazo:` ou `sgpe_iniciativas` precisa acompanhar
        if ($prazoTag !== null && $prazoTag !== '' && $prazoMeta === null) {
            $this->sincronizarPrazoEntrega(
                $entrega,
                $prazoTag,
                $dataFimCarbon ? $dataFimCarbon->format('Y-m-d') : null
            );
        }
    }

    /**
     * Sincroniza todas as entregas de um PlanoEntrega salvo manualmente.
     */
    public function garantirConsistenciaPlanoManual(PlanoEntrega $planoEntrega): void
    {
        $entregas = PlanoEntregaEntrega::query()
            ->where('plano_entrega_id', $planoEntrega->id)
            ->whereNull('deleted_at')
            ->get();

        foreach ($entregas as $entrega) {
            $this->garantirConsistenciaEntregaManual($entrega);
        }
    }

    private function sincronizarSgpeIniciativaSeExistir(PlanoEntregaEntrega $entrega, string $novoPrazoTexto): int
    {
        if (!Schema::hasTable('sgpe_iniciativas')) {
            return 0;
        }

        $sigla = trim((string) ($entrega->planoEntrega?->unidade?->sigla ?? $entrega->unidade?->sigla ?? ''));
        $acao = trim((string) $entrega->descricao);

        if ($sigla === '' || $acao === '') {
            return 0;
        }

        return DB::table('sgpe_iniciativas')
            ->where('sigla_unidade', $sigla)
            ->where('acao', $acao)
            ->update([
                'prazo' => $novoPrazoTexto,
            ]);
    }

    private static function extrairDataExplicita(string $texto, Carbon $inicioBase): ?Carbon
    {
        $lower = mb_strtolower($texto);

        // 1. Data exata dd/mm/yyyy
        if (preg_match('/\b(\d{2})\/(\d{2})\/(20\d{2})\b/', $texto, $m)) {
            $dia = (int) $m[1];
            $mes = (int) $m[2];
            $ano = (int) $m[3];
            if (checkdate($mes, $dia, $ano)) {
                return Carbon::createFromDate($ano, $mes, $dia)->endOfDay();
            }
        }

        // 2. Data exata yyyy-mm-dd
        if (preg_match('/\b(20\d{2})-(\d{2})-(\d{2})\b/', $texto, $m)) {
            $ano = (int) $m[1];
            $mes = (int) $m[2];
            $dia = (int) $m[3];
            if (checkdate($mes, $dia, $ano)) {
                return Carbon::createFromDate($ano, $mes, $dia)->endOfDay();
            }
        }

        // 3. Mês/Ano explícito por extenso ou abreviado ("Até jun/2027", "março de 2027", "dez/2027")
        $nomesRegex = implode('|', array_keys(self::MESES_PT));
        if (preg_match('/\b(' . $nomesRegex . ')\s*(?:\/|de\s+|\s+)(20\d{2})\b/u', $lower, $m)) {
            $mes = self::MESES_PT[$m[1]] ?? null;
            $ano = (int) $m[2];
            if ($mes !== null && $ano >= 2025 && $ano <= 2050) {
                return Carbon::create($ano, $mes, 1)->endOfMonth()->endOfDay();
            }
        }

        // 4. Mês/Ano numérico ("03/2027", "2027-03")
        if (preg_match('/\b(0?[1-9]|1[0-2])\/(20\d{2})\b/', $texto, $m)) {
            return Carbon::create((int) $m[2], (int) $m[1], 1)->endOfMonth()->endOfDay();
        }
        if (preg_match('/\b(20\d{2})-(0[1-9]|1[0-2])\b/', $texto, $m)) {
            return Carbon::create((int) $m[1], (int) $m[2], 1)->endOfMonth()->endOfDay();
        }

        // 5. Trimestre/Semestre com ano ("1º sem/2027", "2º trimestre de 2027", "1T/2027", "2S/2027")
        if (preg_match('/\b([1-4])[º°]?\s*(?:trimestre|trim\.?|t)\s*(?:de\s+|\/|\s+)?(20\d{2})\b/u', $lower, $m)) {
            $mes = ((int) $m[1]) * 3;
            return Carbon::create((int) $m[2], $mes, 1)->endOfMonth()->endOfDay();
        }
        if (preg_match('/\b([1-2])[º°]?\s*(?:semestre|sem\.?|s)\s*(?:de\s+|\/|\s+)?(20\d{2})\b/u', $lower, $m)) {
            $mes = ((int) $m[1]) * 6;
            return Carbon::create((int) $m[2], $mes, 1)->endOfMonth()->endOfDay();
        }

        // 6. Prazo relativo puro em dias ("90 dias", "90 a 120 dias") sem data/mês explícito
        if (preg_match('/\b(\d{1,3})\s*(?:a\s*(\d{1,3})\s*)?dias\b/u', $lower, $m)) {
            $dias = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : (int) $m[1];
            if ($dias > 0 && $dias <= 1460) {
                return $inicioBase->copy()->addDays($dias)->endOfDay();
            }
        }

        return null;
    }
}
