<?php

declare(strict_types=1);

namespace App\V2\Planejamento\Kpi;

class KpiCalculoHelper
{
    public const POLARIDADES = ['MAIOR_MELHOR', 'MENOR_MELHOR'];
    public const PERIODICIDADES = ['MENSAL', 'TRIMESTRAL', 'SEMESTRAL', 'ANUAL'];
    public const ANOS_CICLO = [2026, 2027, 2028, 2029, 2030];

    /**
     * Infere a ficha técnica inicial de um KR a partir do seu texto descritivo.
     *
     * @return array{
     *   unidade_medida: string,
     *   polaridade: string,
     *   baseline: float,
     *   meta_final: float,
     *   ano_meta_final: int,
     *   metas_anuais: array<string, float>,
     *   periodicidade: string,
     * }
     */
    public static function inferirFichaInicialDoNome(string $nome): array
    {
        $texto = trim($nome);
        $lower = mb_strtolower($texto);

        $anoMetaFinal = 2030;
        if (preg_match('/até\s+(20\d{2})\b/u', $lower, $m)) {
            $anoMetaFinal = max(2026, min(2030, (int) $m[1]));
        }

        $periodicidade = 'TRIMESTRAL';
        if (str_contains($lower, 'anual') || str_contains($lower, 'em cada exercício')) {
            $periodicidade = 'ANUAL';
        } elseif (str_contains($lower, 'mensal')) {
            $periodicidade = 'MENSAL';
        } elseif (str_contains($lower, 'semestral')) {
            $periodicidade = 'SEMESTRAL';
        }

        // 1. "Manter em zero ..."
        if (str_contains($lower, 'manter em zero')) {
            return [
                'unidade_medida' => 'ocorrências',
                'polaridade' => 'MENOR_MELHOR',
                'baseline' => 0.0,
                'meta_final' => 0.0,
                'ano_meta_final' => $anoMetaFinal,
                'metas_anuais' => self::gerarMetasAnuais(0.0, 0.0, $anoMetaFinal, true),
                'periodicidade' => $periodicidade,
            ];
        }

        // 2. "R$ X milhão/milhões"
        if (preg_match('/r\$\s*(\d+(?:[.,]\d+)?)\s*(milh(?:ão|ões))/u', $lower, $m)) {
            $valor = (float) str_replace(',', '.', $m[1]);
            return [
                'unidade_medida' => 'R$ milhões',
                'polaridade' => 'MAIOR_MELHOR',
                'baseline' => 0.0,
                'meta_final' => $valor,
                'ano_meta_final' => $anoMetaFinal,
                'metas_anuais' => self::gerarMetasAnuais(0.0, $valor, $anoMetaFinal, false),
                'periodicidade' => $periodicidade,
            ];
        }

        // 3. "nota X"
        if (preg_match('/\bnota\s+(\d+(?:[.,]\d+)?)\b/u', $lower, $m)) {
            $valor = (float) str_replace(',', '.', $m[1]);
            return [
                'unidade_medida' => 'nota',
                'polaridade' => 'MAIOR_MELHOR',
                'baseline' => 0.0,
                'meta_final' => $valor,
                'ano_meta_final' => $anoMetaFinal,
                'metas_anuais' => self::gerarMetasAnuais(0.0, $valor, $anoMetaFinal, false),
                'periodicidade' => 'ANUAL',
            ];
        }

        // 4. "Reduzir em X%"
        if (preg_match('/reduzir\s+em\s+(\d+(?:[.,]\d+)?)\s*%/u', $lower, $m)) {
            $valor = (float) str_replace(',', '.', $m[1]);
            return [
                'unidade_medida' => '% de redução',
                'polaridade' => 'MAIOR_MELHOR',
                'baseline' => 0.0,
                'meta_final' => $valor,
                'ano_meta_final' => $anoMetaFinal,
                'metas_anuais' => self::gerarMetasAnuais(0.0, $valor, $anoMetaFinal, false),
                'periodicidade' => $periodicidade,
            ];
        }

        // 5. Percentual genérico ("X%")
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*%/u', $lower, $m)) {
            $valor = (float) str_replace(',', '.', $m[1]);
            $constanteAnual = str_contains($lower, 'em cada exercício')
                || str_contains($lower, 'manter índice')
                || str_contains($lower, 'garantir a apuração de 100%')
                || str_contains($lower, 'garantir retorno conclusivo a 100%')
                || str_contains($lower, 'análise jurídica prévia em 100%')
                || str_contains($lower, 'responder ao menos 90%');

            return [
                'unidade_medida' => '%',
                'polaridade' => 'MAIOR_MELHOR',
                'baseline' => 0.0,
                'meta_final' => $valor,
                'ano_meta_final' => $anoMetaFinal,
                'metas_anuais' => self::gerarMetasAnuais(0.0, $valor, $anoMetaFinal, $constanteAnual),
                'periodicidade' => $periodicidade,
            ];
        }

        // 6. Quantidade inteira explícita (ex.: "Nomear 25 servidores", "Implementar 4 projetos", "ao menos 2 novos convênios")
        $semCodigo = preg_replace('/^\[[^\]]+\]\s*kr\d+\s*:\s*/iu', '', $texto) ?? $texto;
        if (preg_match('/\b(\d{1,4})\s+(?:novos?\s+)?(?:convênios|macrotemas|servidores|procuradores|projetos|planos|sistemas|unidades)\b/iu', $semCodigo, $m)) {
            $valor = (float) $m[1];
            return [
                'unidade_medida' => 'qtd',
                'polaridade' => 'MAIOR_MELHOR',
                'baseline' => 0.0,
                'meta_final' => $valor,
                'ano_meta_final' => $anoMetaFinal,
                'metas_anuais' => self::gerarMetasAnuais(0.0, $valor, $anoMetaFinal, false, true),
                'periodicidade' => $periodicidade,
            ];
        }

        // 7. Fallback qualitativo/progressivo
        return [
            'unidade_medida' => '%',
            'polaridade' => 'MAIOR_MELHOR',
            'baseline' => 0.0,
            'meta_final' => 100.0,
            'ano_meta_final' => $anoMetaFinal,
            'metas_anuais' => self::gerarMetasAnuais(0.0, 100.0, $anoMetaFinal, false),
            'periodicidade' => $periodicidade,
        ];
    }

    /**
     * Gera cronograma de metas anuais (2026..anoMetaFinal).
     *
     * @return array<string, float>
     */
    public static function gerarMetasAnuais(
        float $baseline,
        float $metaFinal,
        int $anoMetaFinal,
        bool $constante = false,
        bool $arredondarInteiro = false,
    ): array {
        $anoIni = 2026;
        $anoFim = max($anoIni, min(2030, $anoMetaFinal));
        $passos = max(1, ($anoFim - $anoIni) + 1);
        $metas = [];

        for ($ano = $anoIni; $ano <= $anoFim; $ano++) {
            if ($constante) {
                $val = $metaFinal;
            } else {
                $fator = (($ano - $anoIni) + 1) / $passos;
                $val = $baseline + (($metaFinal - $baseline) * $fator);
            }
            $val = $arredondarInteiro ? round($val, 0) : round($val, 2);
            $metas[(string) $ano] = $val;
        }

        return $metas;
    }

    /**
     * Resolve a meta prevista para um determinado ano.
     *
     * @param array<string|int, mixed>|null $metasAnuais
     */
    public static function resolverMetaDoAno(?array $metasAnuais, int $ano, ?float $metaFinal): ?float
    {
        if (is_array($metasAnuais) && !empty($metasAnuais)) {
            $chave = (string) $ano;
            if (array_key_exists($chave, $metasAnuais) && $metasAnuais[$chave] !== null && $metasAnuais[$chave] !== '') {
                return round((float) $metasAnuais[$chave], 2);
            }

            $anosDefinidos = array_map('intval', array_keys($metasAnuais));
            sort($anosDefinidos);
            $ultimoMenor = null;
            foreach ($anosDefinidos as $a) {
                if ($a <= $ano && $metasAnuais[(string) $a] !== null && $metasAnuais[(string) $a] !== '') {
                    $ultimoMenor = round((float) $metasAnuais[(string) $a], 2);
                }
            }
            if ($ultimoMenor !== null) {
                return $ultimoMenor;
            }
        }

        return $metaFinal !== null ? round($metaFinal, 2) : null;
    }

    /**
     * Calcula o percentual de atingimento do KPI (0..100) comparando valor apurado vs meta prevista.
     */
    public static function calcularAtingimentoKpi(
        ?float $baseline,
        ?float $metaAlvo,
        ?float $valorApurado,
        string $polaridade = 'MAIOR_MELHOR',
    ): ?float {
        if ($valorApurado === null || $metaAlvo === null) {
            return null;
        }

        $pol = mb_strtoupper(trim($polaridade));

        if ($pol === 'MENOR_MELHOR') {
            if ($valorApurado <= $metaAlvo) {
                return 100.0;
            }
            if ($baseline !== null && $baseline > $metaAlvo) {
                $pct = (($baseline - $valorApurado) / ($baseline - $metaAlvo)) * 100.0;
                return round(max(0.0, min(100.0, $pct)), 1);
            }
            if ($metaAlvo <= 0.0) {
                return 0.0;
            }
            $pct = ($metaAlvo / max($valorApurado, 0.0001)) * 100.0;
            return round(max(0.0, min(100.0, $pct)), 1);
        }

        // MAIOR_MELHOR
        $base = $baseline ?? 0.0;
        if ($metaAlvo > $base) {
            $pct = (($valorApurado - $base) / ($metaAlvo - $base)) * 100.0;
            return round(max(0.0, min(100.0, $pct)), 1);
        }

        if ($metaAlvo <= 0.0) {
            return $valorApurado >= $metaAlvo ? 100.0 : 0.0;
        }

        $pct = ($valorApurado / $metaAlvo) * 100.0;
        return round(max(0.0, min(100.0, $pct)), 1);
    }

    /**
     * Calcula o rollup ponderado de entregas vinculadas: sum(progresso * peso) / sum(peso).
     *
     * @param list<array{progresso: float|int, peso: float|int}> $itens
     */
    public static function calcularRollupPonderado(array $itens): float
    {
        $somaPonderada = 0.0;
        $somaPesos = 0.0;

        foreach ($itens as $item) {
            $peso = max(0.0, (float) ($item['peso'] ?? 1.0));
            $progresso = max(0.0, min(100.0, (float) ($item['progresso'] ?? 0.0)));
            if ($peso <= 0.0) {
                continue;
            }
            $somaPonderada += ($progresso * $peso);
            $somaPesos += $peso;
        }

        if ($somaPesos <= 0.0) {
            return 0.0;
        }

        return round($somaPonderada / $somaPesos, 1);
    }

    /**
     * Classifica o farol estratégico do KR combinando KPI apurado (prioritário) e avanço ponderado das ações.
     */
    public static function classificarFarol(?float $atingimentoKpi, float $progressoAcoes, int $acoesAtrasadas = 0): string
    {
        if ($atingimentoKpi !== null) {
            if ($atingimentoKpi >= 70.0 && $acoesAtrasadas === 0) {
                return 'NO_ALVO';
            }
            if ($atingimentoKpi >= 40.0) {
                return 'ATENCAO';
            }

            return 'CRITICO';
        }

        if ($progressoAcoes <= 0.0 && $acoesAtrasadas === 0) {
            return 'SEM_MEDICAO';
        }

        if ($progressoAcoes >= 70.0 && $acoesAtrasadas === 0) {
            return 'NO_ALVO';
        }
        if ($progressoAcoes >= 40.0 || ($progressoAcoes > 0.0 && $acoesAtrasadas === 0)) {
            return 'ATENCAO';
        }

        return 'CRITICO';
    }

    public static function extrairCodigoKr(string $nome): string
    {
        if (preg_match('/\[([^\]]+)\]/', $nome, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/\b(E\d+\.O\d+(?:\.KR\d+)?|KR\d+|OE\d+)\b/i', $nome, $m)) {
            return mb_strtoupper($m[1]);
        }

        return mb_substr(trim($nome), 0, 14);
    }

    public static function limparTituloKr(string $nome): string
    {
        $limpo = preg_replace('/^\[[^\]]+\]\s*(?:KR\d+\s*:\s*)?/iu', '', trim($nome)) ?? trim($nome);
        return trim($limpo);
    }
}
