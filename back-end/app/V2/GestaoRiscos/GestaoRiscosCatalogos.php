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
