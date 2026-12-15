<?php

declare(strict_types=1);

namespace App\V2\GestaoRiscos;

final class GestaoRiscosCatalogos
{
    public const RELEVANCIAS = [
        ['value' => 'MAXIMA', 'label' => 'Máxima', 'peso' => 4, 'descricao' => 'Impacto estrutural imediato na missão institucional'],
        ['value' => 'ALTA', 'label' => 'Alta', 'peso' => 3, 'descricao' => 'Afeta diretamente o cumprimento da missão institucional'],
        ['value' => 'MODERADA', 'label' => 'Moderada', 'peso' => 2, 'descricao' => 'Afeta significativamente, mas de forma indireta'],
        ['value' => 'BAIXA', 'label' => 'Baixa', 'peso' => 1, 'descricao' => 'Baixo reflexo sobre a missão institucional'],
    ];

    public const ATUACOES = [
        ['value' => 'MAXIMA', 'label' => 'Máxima', 'peso' => 4, 'descricao' => 'Exige resposta imediata; ações corretivas sem demora'],
        ['value' => 'ALTA', 'label' => 'Alta', 'peso' => 3, 'descricao' => 'Requer priorização no curto prazo com monitoramento direto'],
        ['value' => 'MEDIA', 'label' => 'Média', 'peso' => 2, 'descricao' => 'Necessita atenção em prazo razoável e cronograma definido'],
        ['value' => 'MINIMA', 'label' => 'Mínima', 'peso' => 1, 'descricao' => 'Não requer ação imediata; monitoramento periódico'],
    ];

    public const PROBABILIDADES = [
        ['value' => 5, 'label' => 'Quase Certo', 'sigla' => '5', 'descricao' => 'Evento esperado na maioria das circunstâncias (> 80%)'],
        ['value' => 4, 'label' => 'Provável', 'sigla' => '4', 'descricao' => 'Alta chance de ocorrer no ciclo (50% a 80%)'],
        ['value' => 3, 'label' => 'Possível', 'sigla' => '3', 'descricao' => 'Pode ocorrer em algum momento do ciclo (25% a 50%)'],
        ['value' => 2, 'label' => 'Pouco Provável', 'sigla' => '2', 'descricao' => 'Baixa chance de ocorrência no ciclo (5% a 25%)'],
        ['value' => 1, 'label' => 'Raro', 'sigla' => '1', 'descricao' => 'Ocorrência apenas em situações excepcionais (< 5%)'],
    ];

    public const IMPACTOS = [
        ['value' => 1, 'label' => 'Insignificante', 'sigla' => '1', 'descricao' => 'Efeito mínimo, absorvido pela rotina operacional'],
        ['value' => 2, 'label' => 'Menor', 'sigla' => '2', 'descricao' => 'Efeito localizado, reversível no curto prazo'],
        ['value' => 3, 'label' => 'Moderado', 'sigla' => '3', 'descricao' => 'Compromete metas parciais ou gera retrabalho relevante'],
        ['value' => 4, 'label' => 'Maior', 'sigla' => '4', 'descricao' => 'Impacto severo em metas estratégicas, finanças ou imagem'],
        ['value' => 5, 'label' => 'Catastrófico', 'sigla' => '5', 'descricao' => 'Compromete a continuidade ou a missão institucional'],
    ];

    public const CATEGORIAS = [
        ['value' => 'OPERACIONAL', 'label' => 'Operacional e Prazos'],
        ['value' => 'TECNOLOGICO', 'label' => 'Tecnológico / Sistemas'],
        ['value' => 'ORCAMENTARIO', 'label' => 'Orçamentário e Financeiro'],
        ['value' => 'JURIDICO', 'label' => 'Jurídico e Contencioso'],
        ['value' => 'PESSOAS', 'label' => 'Pessoas e Competências'],
        ['value' => 'INTEGRIDADE', 'label' => 'Integridade e Conformidade'],
        ['value' => 'ESTRATEGICO', 'label' => 'Governança e Planejamento'],
        ['value' => 'IMAGEM', 'label' => 'Imagem e Comunicação'],
    ];

    public const STATUS_RISCO = [
        ['value' => 'IDENTIFICADO', 'label' => 'Identificado'],
        ['value' => 'EM_TRATAMENTO', 'label' => 'Em Tratamento'],
        ['value' => 'MONITORADO', 'label' => 'Monitorado'],
        ['value' => 'CONTINGENCIA_ACIONADA', 'label' => 'Contingência Acionada'],
        ['value' => 'ENCERRADO', 'label' => 'Encerrado'],
    ];

    public const TIPOS_FATOR = [
        ['value' => 'OPERACIONAL', 'label' => 'Operacional'],
        ['value' => 'TECNOLOGICO', 'label' => 'Tecnológico'],
        ['value' => 'ORCAMENTARIO', 'label' => 'Orçamentário'],
        ['value' => 'NORMATIVO', 'label' => 'Normativo / Legal'],
        ['value' => 'PESSOAS', 'label' => 'Pessoas / Capacidade'],
        ['value' => 'ESTRUTURAL', 'label' => 'Estrutural'],
        ['value' => 'EXTERNO', 'label' => 'Fator Externo'],
    ];

    public const DIMENSOES_IMPACTO = [
        ['value' => 'MISSAO', 'label' => 'Missão Institucional'],
        ['value' => 'FINANCEIRO', 'label' => 'Financeiro / Orçamentário'],
        ['value' => 'JURIDICO', 'label' => 'Jurídico / Judicial'],
        ['value' => 'OPERACIONAL', 'label' => 'Operacional / Prazos'],
        ['value' => 'IMAGEM', 'label' => 'Imagem Institucional'],
    ];

    public const STATUS_MEDIDA = [
        ['value' => 'EM_ANDAMENTO', 'label' => 'Em Andamento'],
        ['value' => 'PLANEJADA', 'label' => 'Planejada / Sugerida'],
        ['value' => 'CONCLUIDA', 'label' => 'Concluída'],
        ['value' => 'CONVERTIDA', 'label' => 'Convertida em Ação Setorial'],
        ['value' => 'DESCARTADA', 'label' => 'Descartada'],
    ];

    public const STATUS_CONTINGENCIA = [
        ['value' => 'PRONTO', 'label' => 'Pronta para Acionamento'],
        ['value' => 'EM_ALERTA', 'label' => 'Em Alerta'],
        ['value' => 'ACIONADO', 'label' => 'Acionada'],
        ['value' => 'EXECUTADO', 'label' => 'Executada'],
    ];

    public const PAPEIS_OBJETIVO = [
        ['value' => 'EXPOSICAO_KR', 'label' => 'Ameaça / Exposição ao KR'],
        ['value' => 'MITIGACAO_KR', 'label' => 'Mitigado pelo KR'],
    ];

    public const PAPEIS_ENTREGA = [
        ['value' => 'MEDIDA_ADOTADA', 'label' => 'Medida Adotada / Contínua'],
        ['value' => 'ACAO_PLANEJADA', 'label' => 'Ação Corretiva / Planejada'],
    ];

    public const PAPEIS_PROJETO = [
        ['value' => 'ESTRUTURANTE', 'label' => 'Iniciativa Estruturante'],
        ['value' => 'CONTINGENCIA', 'label' => 'Apoio à Contingência'],
    ];

    public const NIVEIS_LABELS = [
        'CRITICO' => 'Crítico',
        'ALTO' => 'Alto',
        'MEDIO' => 'Médio',
        'BAIXO' => 'Baixo',
    ];

    public static function pesoRelevancia(string $val): int
    {
        foreach (self::RELEVANCIAS as $item) {
            if ($item['value'] === $val) {
                return $item['peso'];
            }
        }
        return 2;
    }

    public static function pesoAtuacao(string $val): int
    {
        foreach (self::ATUACOES as $item) {
            if ($item['value'] === $val) {
                return $item['peso'];
            }
        }
        return 2;
    }

    public static function labelDe(array $lista, ?string $value): string
    {
        if (!$value) {
            return '-';
        }
        foreach ($lista as $item) {
            if ($item['value'] === $value) {
                return $item['label'];
            }
        }
        return $value;
    }

    /**
     * Classificação exclusiva pela matriz 4x4 (Relevância x Necessidade de Atuação).
     */
    public static function nivelPorRelevanciaAtuacao(string $relevancia, string $atuacao): string
    {
        $score = self::pesoRelevancia($relevancia) * self::pesoAtuacao($atuacao);
        if ($score >= 12) {
            return 'CRITICO';
        }
        if ($score >= 6) {
            return 'ALTO';
        }
        if ($score >= 3) {
            return 'MEDIO';
        }
        return 'BAIXO';
    }

    /**
     * Classificação exclusiva pela matriz 5x5 (Probabilidade x Impacto).
     */
    public static function nivelPorProbabilidadeImpacto(int $probabilidade, int $impacto): string
    {
        $score = max(1, min(5, $probabilidade)) * max(1, min(5, $impacto));
        if ($score >= 16) {
            return 'CRITICO';
        }
        if ($score >= 10) {
            return 'ALTO';
        }
        if ($score >= 5) {
            return 'MEDIO';
        }
        return 'BAIXO';
    }

    /**
     * Intensidade visual do mapa de calor (0 = vazia; 1..3 = concentração crescente de riscos na célula).
     */
    public static function intensidadeHeatmap(int $total, int $maxTotal): int
    {
        if ($total <= 0) {
            return 0;
        }
        if ($total === 1) {
            return 1;
        }
        $ratio = $maxTotal > 0 ? ($total / $maxTotal) : 1.0;
        if ($total >= 6 || $ratio > 0.70) {
            return 3;
        }
        if ($total >= 3 || $ratio > 0.35) {
            return 2;
        }
        return 1;
    }

    /**
     * Paleta semântica sóbria (classificação x intensidade) para PDF/DOCX e consistência com a UI.
     *
     * @return array{bg: string, fg: string, sub: string}
     */
    public static function coresHeatmap(string $nivel, int $intensidade): array
    {
        $nivelNorm = strtoupper($nivel);
        $grau = max(0, min(3, $intensidade));

        $paleta = [
            'BAIXO' => [
                0 => ['bg' => 'F4F9F6', 'fg' => '64748B', 'sub' => '94A3B8'],
                1 => ['bg' => 'DCFCE7', 'fg' => '166534', 'sub' => '15803D'],
                2 => ['bg' => 'BBF7D0', 'fg' => '14532D', 'sub' => '166534'],
                3 => ['bg' => '86EFAC', 'fg' => '14532D', 'sub' => '14532D'],
            ],
            'MEDIO' => [
                0 => ['bg' => 'FDFBF2', 'fg' => '64748B', 'sub' => '94A3B8'],
                1 => ['bg' => 'FEF3C7', 'fg' => '92400E', 'sub' => 'A16207'],
                2 => ['bg' => 'FDE68A', 'fg' => '78350F', 'sub' => '92400E'],
                3 => ['bg' => 'FCD34D', 'fg' => '713F12', 'sub' => '78350F'],
            ],
            'ALTO' => [
                0 => ['bg' => 'FDF6F0', 'fg' => '64748B', 'sub' => '94A3B8'],
                1 => ['bg' => 'FFEDD5', 'fg' => '9A3412', 'sub' => 'C2410C'],
                2 => ['bg' => 'FED7AA', 'fg' => '7C2D12', 'sub' => '9A3412'],
                3 => ['bg' => 'FDBA74', 'fg' => '7C2D12', 'sub' => '7C2D12'],
            ],
            'CRITICO' => [
                0 => ['bg' => 'FDF2F2', 'fg' => '64748B', 'sub' => '94A3B8'],
                1 => ['bg' => 'FEE2E2', 'fg' => '991B1B', 'sub' => 'B91C1C'],
                2 => ['bg' => 'FECACA', 'fg' => '7F1D1D', 'sub' => '991B1B'],
                3 => ['bg' => 'FCA5A5', 'fg' => '7F1D1D', 'sub' => '7F1D1D'],
            ],
        ];

        return $paleta[$nivelNorm][$grau] ?? $paleta['MEDIO'][$grau];
    }

    /**
     * Calcula criticidade combinando matriz 2D (Relevância x Atuação) e matriz P x I.
     */
    public static function calcularNivelInerente(string $relevancia, string $atuacao, int $probabilidade, int $impacto): string
    {
        $scoreMatriz = self::pesoRelevancia($relevancia) * self::pesoAtuacao($atuacao);
        $scorePI = max(1, min(5, $probabilidade)) * max(1, min(5, $impacto));

        if ($scoreMatriz >= 12 || $scorePI >= 16) {
            return 'CRITICO';
        }
        if ($scoreMatriz >= 6 || $scorePI >= 10) {
            return 'ALTO';
        }
        if ($scoreMatriz >= 3 || $scorePI >= 5) {
            return 'MEDIO';
        }
        return 'BAIXO';
    }

    public static function catalogosParaFrontEnd(): array
    {
        return [
            'relevancias' => self::RELEVANCIAS,
            'atuacoes' => self::ATUACOES,
            'probabilidades' => self::PROBABILIDADES,
            'impactos' => self::IMPACTOS,
            'categorias' => self::CATEGORIAS,
            'status_risco' => self::STATUS_RISCO,
            'tipos_fator' => self::TIPOS_FATOR,
            'dimensoes_impacto' => self::DIMENSOES_IMPACTO,
            'status_medida' => self::STATUS_MEDIDA,
            'status_contingencia' => self::STATUS_CONTINGENCIA,
            'papeis_objetivo' => self::PAPEIS_OBJETIVO,
            'papeis_entrega' => self::PAPEIS_ENTREGA,
            'papeis_projeto' => self::PAPEIS_PROJETO,
        ];
    }
}
