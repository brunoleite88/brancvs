<?php

declare(strict_types=1);

use App\V2\GestaoRiscos\GestaoRiscosCatalogos;
use App\V2\GestaoRiscos\GestaoRiscosDocxExporter;
use App\V2\GestaoRiscos\GestaoRiscosPdfExporter;

function buildMockPainelRiscos(string $orientacao = 'paisagem'): array
{
    return [
        'gerado_em' => '11/12/2026 14:30',
        'opcoes_documento' => ['orientacao' => $orientacao],
        'escopo_documento' => [
            'entidade_nome' => 'Procuradoria Geral do Estado do Maranhão',
            'entidade_sigla' => 'PGE-MA',
            'cabecalho_orgao' => 'Procuradoria Geral do Estado do Maranhão — PGE-MA',
            'local_emissao' => 'São Luís – MA',
            'ano_emissao' => '2026',
            'abrangencia' => 'INSTITUCIONAL',
            'abrangencia_label' => 'Institucional (Todas as Unidades no Escopo)',
            'unidade' => null,
            'planejamento' => [
                'id' => 'pl-1',
                'nome' => 'Plano Estratégico Institucional PGE-MA 2026–2030',
                'periodo' => '01/01/2026 a 31/12/2030',
                'missao' => 'Representar judicial e extrajudicialmente o Estado.',
                'visao' => 'Ser reconhecida como órgão de excelência.',
            ],
            'filtros_aplicados' => [],
            'slug' => 'institucional',
        ],
        'resumo' => [
            'total_riscos' => 2,
            'criticos_altos' => 1,
            'atuacao_maxima' => 1,
            'contingencias_alerta_acionadas' => 1,
            'revisoes_vencidas' => 0,
            'medidas_adotadas' => 1,
            'providencias_sugeridas' => 1,
            'indice_mitigacao_medio' => 45.0,
            'entregas_vinculadas' => 1,
            'projetos_vinculados' => 0,
            'krs_expostos' => 1,
            'acoes_atrasadas' => 0,
        ],
        'matriz' => [
            'max_total' => 4,
            'colunas' => [
                ['value' => 'MINIMA', 'label' => 'Mínima'],
                ['value' => 'MEDIA', 'label' => 'Média'],
                ['value' => 'ALTA', 'label' => 'Alta'],
                ['value' => 'MAXIMA', 'label' => 'Máxima'],
            ],
            'linhas' => [
                [
                    'relevancia' => 'MAXIMA',
                    'relevancia_label' => 'Máxima',
                    'celulas' => [
                        ['relevancia' => 'MAXIMA', 'necessidade_atuacao' => 'MINIMA', 'score' => 4, 'nivel' => 'MEDIO', 'nivel_label' => 'Médio', 'total' => 0, 'intensidade' => 0],
                        ['relevancia' => 'MAXIMA', 'necessidade_atuacao' => 'MEDIA', 'score' => 8, 'nivel' => 'ALTO', 'nivel_label' => 'Alto', 'total' => 1, 'intensidade' => 1],
                        ['relevancia' => 'MAXIMA', 'necessidade_atuacao' => 'ALTA', 'score' => 12, 'nivel' => 'CRITICO', 'nivel_label' => 'Crítico', 'total' => 4, 'intensidade' => 3],
                        ['relevancia' => 'MAXIMA', 'necessidade_atuacao' => 'MAXIMA', 'score' => 16, 'nivel' => 'CRITICO', 'nivel_label' => 'Crítico', 'total' => 0, 'intensidade' => 0],
                    ],
                ],
                [
                    'relevancia' => 'BAIXA',
                    'relevancia_label' => 'Baixa',
                    'celulas' => [
                        ['relevancia' => 'BAIXA', 'necessidade_atuacao' => 'MINIMA', 'score' => 1, 'nivel' => 'BAIXO', 'nivel_label' => 'Baixo', 'total' => 1, 'intensidade' => 1],
                        ['relevancia' => 'BAIXA', 'necessidade_atuacao' => 'MEDIA', 'score' => 2, 'nivel' => 'BAIXO', 'nivel_label' => 'Baixo', 'total' => 0, 'intensidade' => 0],
                        ['relevancia' => 'BAIXA', 'necessidade_atuacao' => 'ALTA', 'score' => 3, 'nivel' => 'MEDIO', 'nivel_label' => 'Médio', 'total' => 0, 'intensidade' => 0],
                        ['relevancia' => 'BAIXA', 'necessidade_atuacao' => 'MAXIMA', 'score' => 4, 'nivel' => 'MEDIO', 'nivel_label' => 'Médio', 'total' => 0, 'intensidade' => 0],
                    ],
                ],
            ],
        ],
        'matriz_probabilidade_impacto' => [
            'max_total' => 2,
            'colunas' => array_map(fn($c) => ['value' => $c['value'], 'label' => $c['label'], 'sigla' => $c['sigla']], GestaoRiscosCatalogos::IMPACTOS),
            'linhas' => array_map(function ($prob) {
                return [
                    'probabilidade' => $prob['value'],
                    'probabilidade_label' => $prob['label'],
                    'probabilidade_sigla' => $prob['sigla'],
                    'celulas' => array_map(function ($imp) use ($prob) {
                        $score = $prob['value'] * $imp['value'];
                        $nivel = GestaoRiscosCatalogos::nivelPorProbabilidadeImpacto($prob['value'], $imp['value']);
                        $total = ($prob['value'] === 4 && $imp['value'] === 5) ? 2 : 0;
                        return [
                            'probabilidade' => $prob['value'],
                            'impacto' => $imp['value'],
                            'score' => $score,
                            'nivel' => $nivel,
                            'nivel_label' => GestaoRiscosCatalogos::NIVEIS_LABELS[$nivel],
                            'total' => $total,
                            'intensidade' => GestaoRiscosCatalogos::intensidadeHeatmap($total, 2),
                        ];
                    }, GestaoRiscosCatalogos::IMPACTOS),
                ];
            }, GestaoRiscosCatalogos::PROBABILIDADES),
        ],
        'exposicao_por_eixo' => [],
        'governanca_unidades' => [
            ['sigla' => 'PGAAE', 'nome' => 'Procuradoria-Geral Adjunta para Assuntos Estratégicos', 'gestor' => 'Gestor Teste', 'papeis' => 'Unidade Gestora', 'riscos_gestora' => 2, 'entregas_qtd' => 1, 'contingencias_qtd' => 1],
        ],
        'cronograma_tratamento' => [
            'acoes_tratamento' => [
                ['risco_codigo' => 'R-01', 'tipo' => 'Providência Sugerida', 'titulo' => 'Automação de alertas', 'responsavel' => 'PGAAE', 'prazo' => 'A pactuar', 'progresso' => '-', 'situacao' => 'Prioridade ALTA (Planejada)'],
            ],
            'agenda_revisoes' => [
                ['risco_codigo' => 'R-01', 'risco_titulo' => 'Perda de prazo processual', 'unidade' => 'PGAAE', 'nivel_inerente' => 'Crítico', 'proxima_revisao' => '31/12/2026', 'situacao' => 'Agendada'],
            ],
        ],
        'plano_contingencias' => [
            'resumo' => [
                'total_contingencias' => 1,
                'riscos_cobertos' => 1,
                'riscos_sem_contingencia' => 1,
                'prontas' => 0,
                'em_alerta' => 1,
                'acionadas' => 0,
                'executadas' => 0,
                'incidentes_registrados' => 0,
                'desvios_entrega_ativos' => 0,
            ],
            'matriz_acionamento' => [
                [
                    'risco_codigo' => 'R-01',
                    'risco_titulo' => 'Perda de prazo processual',
                    'risco_nivel' => 'Crítico',
                    'contingencia_titulo' => 'Força-tarefa emergencial',
                    'gatilho' => 'Acúmulo acima de 20 prazos críticos',
                    'acao_contingencial' => 'Redistribuir acervo prioritário',
                    'unidade_sigla' => 'PGAAE',
                    'gestor_executor' => 'Gestor Teste',
                    'status' => 'EM_ALERTA',
                    'status_label' => 'Em Alerta',
                    'acionado_em' => null,
                    'observacao_acionamento' => null,
                    'desvios_entrega' => [],
                ],
            ],
            'riscos_sem_contingencia' => [
                ['codigo' => 'R-02', 'titulo' => 'Risco secundário', 'nivel_inerente' => 'Baixo', 'atuacao' => 'Mínima', 'responsaveis' => 'PGAAE', 'desvios_ativos' => 0],
            ],
            'historico_incidentes' => [],
        ],
        'riscos' => [
            [
                'id' => 'r-1',
                'codigo' => 'R-01',
                'titulo' => 'Perda de prazo processual',
                'descricao_evento' => 'Falha no acompanhamento de intimações eletrônicas.',
                'relevancia' => 'MAXIMA',
                'relevancia_label' => 'Máxima',
                'necessidade_atuacao' => 'ALTA',
                'atuacao_label' => 'Alta',
                'probabilidade' => 4,
                'impacto' => 5,
                'nivel_inerente' => 'CRITICO',
                'nivel_inerente_label' => 'Crítico',
                'nivel_residual' => 'ALTO',
                'nivel_residual_label' => 'Alto',
                'status' => 'EM_TRATAMENTO',
                'status_label' => 'Em Tratamento',
                'indice_mitigacao_pct' => 45.0,
                'responsaveis_siglas' => 'PGAAE',
                'alertas_dinamicos' => ['possui_alerta_gatilho' => false],
                'objetivos' => [],
                'entregas' => [],
                'projetos' => [],
                'fatores' => [['tipo_label' => 'Operacional', 'titulo' => 'Volume elevado', 'descricao' => 'Crescimento anual de demandas']],
                'consequencias' => [['dimensao_label' => 'Jurídico / Judicial', 'severidade' => 'CRITICA', 'titulo' => 'Condenação judicial', 'descricao' => null]],
                'medidas_adotadas' => [['categoria' => 'Monitoramento Ativo', 'titulo' => 'Monitoramento Ativo', 'descricao' => 'Revisão diária de intimações']],
                'providencias_sugeridas' => [['categoria' => 'Automação', 'titulo' => 'Robô de alertas', 'descricao' => 'Integrar PJe com painel']],
                'contingencias' => [['titulo' => 'Força-tarefa', 'status_label' => 'Em Alerta', 'gatilho' => 'Acúmulo > 20', 'acao_contingencial' => 'Redistribuir', 'unidade_sigla' => 'PGAAE']],
            ],
        ],
    ];
}

test('classificações das matrizes 4x4 e 5x5 e intensidade heatmap são consistentes', function () {
    expect(GestaoRiscosCatalogos::nivelPorRelevanciaAtuacao('BAIXA', 'MINIMA'))->toBe('BAIXO');
    expect(GestaoRiscosCatalogos::nivelPorRelevanciaAtuacao('BAIXA', 'MEDIA'))->toBe('BAIXO');
    expect(GestaoRiscosCatalogos::nivelPorRelevanciaAtuacao('MODERADA', 'MINIMA'))->toBe('BAIXO');
    expect(GestaoRiscosCatalogos::nivelPorRelevanciaAtuacao('MODERADA', 'MEDIA'))->toBe('MEDIO');
    expect(GestaoRiscosCatalogos::nivelPorRelevanciaAtuacao('ALTA', 'MEDIA'))->toBe('ALTO');
    expect(GestaoRiscosCatalogos::nivelPorRelevanciaAtuacao('MAXIMA', 'ALTA'))->toBe('CRITICO');
    expect(GestaoRiscosCatalogos::nivelPorRelevanciaAtuacao('MAXIMA', 'MAXIMA'))->toBe('CRITICO');

    expect(GestaoRiscosCatalogos::nivelPorProbabilidadeImpacto(1, 1))->toBe('BAIXO');
    expect(GestaoRiscosCatalogos::nivelPorProbabilidadeImpacto(2, 2))->toBe('BAIXO');
    expect(GestaoRiscosCatalogos::nivelPorProbabilidadeImpacto(3, 3))->toBe('MEDIO');
    expect(GestaoRiscosCatalogos::nivelPorProbabilidadeImpacto(4, 3))->toBe('ALTO');
    expect(GestaoRiscosCatalogos::nivelPorProbabilidadeImpacto(4, 4))->toBe('CRITICO');
    expect(GestaoRiscosCatalogos::nivelPorProbabilidadeImpacto(5, 5))->toBe('CRITICO');

    expect(GestaoRiscosCatalogos::intensidadeHeatmap(0, 10))->toBe(0);
    expect(GestaoRiscosCatalogos::intensidadeHeatmap(1, 10))->toBe(1);
    expect(GestaoRiscosCatalogos::intensidadeHeatmap(4, 10))->toBe(2);
    expect(GestaoRiscosCatalogos::intensidadeHeatmap(10, 10))->toBe(3);

    $c0 = GestaoRiscosCatalogos::coresHeatmap('CRITICO', 0);
    $c3 = GestaoRiscosCatalogos::coresHeatmap('CRITICO', 3);
    expect($c0['bg'])->not->toBe($c3['bg']);

    $dedup = GestaoRiscosPdfExporter::formatarMedidaTexto(['categoria' => 'Monitoramento Ativo', 'titulo' => 'Monitoramento Ativo', 'descricao' => 'Texto']);
    expect($dedup['categoria'])->toBe('');
    expect($dedup['titulo'])->toBe('Monitoramento Ativo');
});

test('exportador DOCX de riscos e contingências segue padrão ABNT do Documento Final sem quebra de divisória', function (string $tipoDoc, string $orientacao) {
    $exporter = new GestaoRiscosDocxExporter();
    $path = $exporter->exportToTempFile(buildMockPainelRiscos($orientacao), $tipoDoc);

    try {
        expect(is_file($path))->toBeTrue();
        $zip = new ZipArchive();
        expect($zip->open($path))->toBeTrue();

        foreach (['word/document.xml', 'word/styles.xml', 'word/settings.xml', 'word/header_abnt.xml', 'word/header_vazio.xml'] as $part) {
            $xml = $zip->getFromName($part);
            expect($xml)->toBeString();
            $dom = new DOMDocument();
            expect(@$dom->loadXML($xml))->toBeTrue("XML inválido em {$part}");
        }

        $docXml = (string) $zip->getFromName('word/document.xml');
        $headerVazio = (string) $zip->getFromName('word/header_vazio.xml');

        expect($headerVazio)->toContain('w:line="20"');
        expect($headerVazio)->toContain('w:sz w:val="2"');
        expect($docXml)->toContain('<w:pgNumType w:start="0"/>');
        expect($docXml)->toContain('SUMÁRIO');
        expect($docXml)->toContain('TOC \o "1-2"');
        expect($docXml)->toContain('w:leader="dot"');
        expect($docXml)->toContain('0F2B4C');
        expect($docXml)->toContain('6C90B8');
        expect($docXml)->toContain('Probabilidade \ Impacto');
        expect($docXml)->not->toContain('Monitoramento Ativo: Monitoramento Ativo');

        $expectedH = $orientacao === 'paisagem'
            ? ['2150', '7450', '1400']
            : ['3000', '11000', '1800'];
        foreach ($expectedH as $h) {
            expect($docXml)->toContain("w:trHeight w:val=\"{$h}\" w:hRule=\"exact\"");
        }

        $zip->close();
    } finally {
        @unlink($path);
    }
})->with([
    ['PLANO_RISCOS', 'paisagem'],
    ['PLANO_RISCOS', 'retrato'],
    ['PLANO_CONTINGENCIAS', 'paisagem'],
    ['PLANO_CONTINGENCIAS', 'retrato'],
]);
