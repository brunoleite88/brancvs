<?php

declare(strict_types=1);

namespace App\V2\Calendario;

use Carbon\Carbon;

class CalendarioPrazoParser
{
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

    private const NOMES_MESES_CURTOS = [
        1 => 'Jan', 2 => 'Fev', 3 => 'Mar', 4 => 'Abr',
        5 => 'Mai', 6 => 'Jun', 7 => 'Jul', 8 => 'Ago',
        9 => 'Set', 10 => 'Out', 11 => 'Nov', 12 => 'Dez',
    ];

    /**
     * Resolve uma expressão textual de prazo em ocorrências dentro da janela [janelaInicio, janelaFim].
     *
     * @return list<array{
     *   precisao: 'EXATA'|'MES_APROXIMADO',
     *   data_iso: ?string,
     *   mes_referencia: string,
     *   prazo_label: string,
     * }>
     */
    public static function resolverOcorrenciasNoPeriodo(
        string $prazoTexto,
        Carbon $janelaInicio,
        Carbon $janelaFim,
        ?Carbon $ancora = null,
    ): array {
        $texto = trim($prazoTexto);
        if ($texto === '') {
            return [];
        }

        $base = ($ancora ? $ancora->copy() : now())->startOfDay();
        $lower = mb_strtolower($texto);
        $mesInicioJanela = $janelaInicio->copy()->startOfMonth();
        $mesFimJanela = $janelaFim->copy()->endOfMonth();
        $temCadencia = self::contemCadenciaRecorrente($lower);

        $ocorrencias = [];
        $mesesEmitidos = [];
        $anoInicioRecorrencia = $base->year;
        $mesMinimoRecorrencia = null;
        $marcoInicialResolvido = false;

        // 1. Data exata dd/mm/yyyy
        if (preg_match('/\b(\d{2})\/(\d{2})\/(\d{4})\b/', $texto, $m)) {
            $dt = Carbon::createFromDate((int) $m[3], (int) $m[2], (int) $m[1])->startOfDay();
            $anoInicioRecorrencia = $dt->year;
            $mesMinimoRecorrencia = $dt->format('Y-m');
            $marcoInicialResolvido = true;
            if ($dt->betweenIncluded($janelaInicio->copy()->startOfDay(), $janelaFim->copy()->endOfDay())) {
                $mesesEmitidos[$dt->format('Y-m')] = true;
                $ocorrencias[] = [
                    'precisao' => 'EXATA',
                    'data_iso' => $dt->format('Y-m-d'),
                    'mes_referencia' => $dt->format('Y-m'),
                    'prazo_label' => $dt->format('d/m/Y'),
                ];
            }

            if (!$temCadencia) {
                return $ocorrencias;
            }
        }

        // 2. Data exata yyyy-mm-dd
        if (!$marcoInicialResolvido && preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $texto, $m)) {
            $dt = Carbon::createFromDate((int) $m[1], (int) $m[2], (int) $m[3])->startOfDay();
            $anoInicioRecorrencia = $dt->year;
            $marcoInicialResolvido = true;
            if ($dt->betweenIncluded($janelaInicio->copy()->startOfDay(), $janelaFim->copy()->endOfDay())) {
                $mesesEmitidos[$dt->format('Y-m')] = true;
                $ocorrencias[] = [
                    'precisao' => 'EXATA',
                    'data_iso' => $dt->format('Y-m-d'),
                    'mes_referencia' => $dt->format('Y-m'),
                    'prazo_label' => $dt->format('d/m/Y'),
                ];
            }

            if (!$temCadencia) {
                return $ocorrencias;
            }
        }

        // 3. Mês/Ano explícito por extenso (ex: "março/2027", "abril de 2026", "jun/2027")
        $nomesRegex = implode('|', array_keys(self::MESES_PT));
        if (!$marcoInicialResolvido && preg_match('/\b(' . $nomesRegex . ')\s*(?:\/|de\s+|\s+)(\d{4})\b/u', $lower, $m)) {
            $mes = self::MESES_PT[$m[1]] ?? null;
            $ano = (int) $m[2];
            if ($mes !== null) {
                $anoInicioRecorrencia = $ano;
                $mesMinimoRecorrencia = sprintf('%04d-%02d', $ano, $mes);
                $marcoInicialResolvido = true;
                foreach (self::emitirMesAproximado($ano, $mes, $texto, $mesInicioJanela, $mesFimJanela) as $occ) {
                    $mesesEmitidos[$occ['mes_referencia']] = true;
                    $ocorrencias[] = $occ;
                }
                if (!$temCadencia) {
                    return $ocorrencias;
                }
            }
        }

        // 4. Mês/Ano numérico (ex: "03/2027" ou "2027-03")
        if (!$marcoInicialResolvido && preg_match('/\b(0?[1-9]|1[0-2])\/(20\d{2})\b/', $texto, $m)) {
            $anoInicioRecorrencia = (int) $m[2];
            $marcoInicialResolvido = true;
            foreach (self::emitirMesAproximado((int) $m[2], (int) $m[1], $texto, $mesInicioJanela, $mesFimJanela) as $occ) {
                $mesesEmitidos[$occ['mes_referencia']] = true;
                $ocorrencias[] = $occ;
            }
            if (!$temCadencia) {
                return $ocorrencias;
            }
        }
        if (!$marcoInicialResolvido && preg_match('/\b(20\d{2})-(0[1-9]|1[0-2])\b/', $texto, $m)) {
            $anoInicioRecorrencia = (int) $m[1];
            $marcoInicialResolvido = true;
            foreach (self::emitirMesAproximado((int) $m[1], (int) $m[2], $texto, $mesInicioJanela, $mesFimJanela) as $occ) {
                $mesesEmitidos[$occ['mes_referencia']] = true;
                $ocorrencias[] = $occ;
            }
            if (!$temCadencia) {
                return $ocorrencias;
            }
        }

        // 5. Trimestre/Semestre com ano (ex: "1º trimestre 2027", "2T/2027", "1º sem/2027", "1º semestre de 2027")
        if (!$marcoInicialResolvido && preg_match('/\b([1-4])[º°]?\s*(?:trimestre|trim\.?|t)\s*(?:de\s+|\/|\s+)?(20\d{2})\b/u', $lower, $m)) {
            $mes = ((int) $m[1]) * 3;
            $anoInicioRecorrencia = (int) $m[2];
            $marcoInicialResolvido = true;
            foreach (self::emitirMesAproximado((int) $m[2], $mes, $texto, $mesInicioJanela, $mesFimJanela) as $occ) {
                $mesesEmitidos[$occ['mes_referencia']] = true;
                $ocorrencias[] = $occ;
            }
            if (!$temCadencia) {
                return $ocorrencias;
            }
        }
        if (!$marcoInicialResolvido && preg_match('/\b([1-2])[º°]?\s*(?:semestre|sem\.?|s)\s*(?:de\s+|\/|\s+)?(20\d{2})\b/u', $lower, $m)) {
            $mes = ((int) $m[1]) * 6;
            $anoInicioRecorrencia = (int) $m[2];
            $marcoInicialResolvido = true;
            foreach (self::emitirMesAproximado((int) $m[2], $mes, $texto, $mesInicioJanela, $mesFimJanela) as $occ) {
                $mesesEmitidos[$occ['mes_referencia']] = true;
                $ocorrencias[] = $occ;
            }
            if (!$temCadencia) {
                return $ocorrencias;
            }
        }

        // 6. Prazo em dias (ex: "30 dias", "90 a 120 dias", "60 dias para edição da portaria")
        if (!$marcoInicialResolvido && preg_match('/\b(\d{1,3})\s*(?:a\s*(\d{1,3})\s*)?dias\b/u', $lower, $m)) {
            $diasAlvo = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : (int) $m[1];
            $dtAlvo = $base->copy()->addDays($diasAlvo);
            $anoInicioRecorrencia = $dtAlvo->year;
            foreach (self::emitirMesAproximado($dtAlvo->year, $dtAlvo->month, $texto, $mesInicioJanela, $mesFimJanela) as $occ) {
                $mesesEmitidos[$occ['mes_referencia']] = true;
                $ocorrencias[] = $occ;
            }

            // Se não possui recorrência periódica explícita além dos dias, retorna apenas esse marco
            if (!$temCadencia) {
                return $ocorrencias;
            }
        }

        // 7. "Imediato" -> mês da data âncora (ou mês atual)
        if (!$marcoInicialResolvido && str_contains($lower, 'imediato')) {
            foreach (self::emitirMesAproximado($base->year, $base->month, $texto, $mesInicioJanela, $mesFimJanela) as $occ) {
                if (!isset($mesesEmitidos[$occ['mes_referencia']])) {
                    $mesesEmitidos[$occ['mes_referencia']] = true;
                    $ocorrencias[] = $occ;
                }
            }
            if (!$temCadencia) {
                return $ocorrencias;
            }
        }

        // 8. Cadências recorrentes explícitas (Quinzenal, Mensal, Bimestral, Trimestral, Semestral, Anual)
        [$anoMin, $anoMax] = self::extrairLimitesAnuais($lower, $anoInicioRecorrencia);

        $mesesCadencia = null;
        if (str_contains($lower, 'mensal') || str_contains($lower, 'quinzenal')) {
            $mesesCadencia = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
        } elseif (str_contains($lower, 'bimestral')) {
            $mesesCadencia = [2, 4, 6, 8, 10, 12];
        } elseif (str_contains($lower, 'trimestral')) {
            $mesesCadencia = [3, 6, 9, 12];
        } elseif (str_contains($lower, 'semestral')) {
            $mesesCadencia = [6, 12];
        } elseif (str_contains($lower, 'anual') || str_contains($lower, 'ciclo anual')) {
            $mesesCadencia = [12];
        }

        if ($mesesCadencia !== null) {
            $cursor = $mesInicioJanela->copy();
            while ($cursor->lte($mesFimJanela)) {
                $ano = $cursor->year;
                $mes = $cursor->month;
                $chave = sprintf('%04d-%02d', $ano, $mes);
                if (
                    $ano >= $anoMin
                    && $ano <= $anoMax
                    && ($mesMinimoRecorrencia === null || strcmp($chave, $mesMinimoRecorrencia) >= 0)
                    && in_array($mes, $mesesCadencia, true)
                ) {
                    if (!isset($mesesEmitidos[$chave])) {
                        $mesesEmitidos[$chave] = true;
                        $ocorrencias[] = [
                            'precisao' => 'MES_APROXIMADO',
                            'data_iso' => null,
                            'mes_referencia' => $chave,
                            'prazo_label' => self::formatarLabelMes($ano, $mes, $texto),
                        ];
                    }
                }
                $cursor->addMonthNoOverflow();
            }

            return $ocorrencias;
        }

        // 9. Marcos de ano específico ("Até 2027", "Final de 2027", "2026–2028") sem ser "Contínuo" genérico
        if (!str_contains($lower, 'contínuo') && !str_contains($lower, 'continuo')) {
            if (preg_match('/(?:até|ate|final\s+de)\s*(20\d{2})\b/u', $lower, $m)) {
                return self::emitirMesAproximado((int) $m[1], 12, $texto, $mesInicioJanela, $mesFimJanela);
            }
            if (preg_match('/\b(20\d{2})\s*[–\-]\s*(20\d{2})\b/u', $lower, $m)) {
                return self::emitirMesAproximado((int) $m[2], 12, $texto, $mesInicioJanela, $mesFimJanela);
            }
        }

        return $ocorrencias;
    }

    public static function calcularQuintoDiaUtil(int $ano, int $mes): Carbon
    {
        $data = Carbon::create($ano, $mes, 1, 0, 0, 0);
        $uteis = 0;
        while ($uteis < 5) {
            if (!$data->isWeekend()) {
                $uteis++;
            }
            if ($uteis < 5) {
                $data->addDay();
            }
        }

        return $data;
    }

    public static function nomeMesCurto(int $mes): string
    {
        return self::NOMES_MESES_CURTOS[$mes] ?? sprintf('%02d', $mes);
    }

    public static function contemCadenciaRecorrente(string $lower): bool
    {
        return str_contains($lower, 'mensal')
            || str_contains($lower, 'quinzenal')
            || str_contains($lower, 'bimestral')
            || str_contains($lower, 'trimestral')
            || str_contains($lower, 'semestral')
            || str_contains($lower, 'anual');
    }

    /** @return array{0: int, 1: int} */
    private static function extrairLimitesAnuais(string $lower, int $anoBase): array
    {
        if (preg_match('/\b(20\d{2})\s*[–\-]\s*(20\d{2})\b/u', $lower, $m)) {
            return [(int) $m[1], (int) $m[2]];
        }
        if (preg_match('/(?:até|ate)\s*(20\d{2})\b/u', $lower, $m)) {
            return [$anoBase, (int) $m[1]];
        }

        return [$anoBase, 2030];
    }

    /**
     * @return list<array{
     *   precisao: 'EXATA'|'MES_APROXIMADO',
     *   data_iso: ?string,
     *   mes_referencia: string,
     *   prazo_label: string,
     * }>
     */
    private static function emitirMesAproximado(
        int $ano,
        int $mes,
        string $textoOriginal,
        Carbon $mesInicioJanela,
        Carbon $mesFimJanela,
    ): array {
        $ref = Carbon::create($ano, $mes, 1)->startOfMonth();
        if (!$ref->betweenIncluded($mesInicioJanela, $mesFimJanela)) {
            return [];
        }

        return [[
            'precisao' => 'MES_APROXIMADO',
            'data_iso' => null,
            'mes_referencia' => sprintf('%04d-%02d', $ano, $mes),
            'prazo_label' => self::formatarLabelMes($ano, $mes, $textoOriginal),
        ]];
    }

    private static function formatarLabelMes(int $ano, int $mes, string $textoOriginal): string
    {
        $curto = self::nomeMesCurto($mes) . '/' . $ano;
        $limpo = trim($textoOriginal);
        if ($limpo === '' || mb_strtolower($limpo) === mb_strtolower($curto)) {
            return $curto;
        }
        if (mb_strlen($limpo) > 48) {
            $limpo = mb_substr($limpo, 0, 45) . '...';
        }

        return "{$curto} ({$limpo})";
    }
}
