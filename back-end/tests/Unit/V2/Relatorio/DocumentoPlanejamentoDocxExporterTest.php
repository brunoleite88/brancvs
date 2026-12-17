<?php

declare(strict_types=1);

use App\V2\Relatorio\DocumentoPlanejamento\DocumentoPlanejamentoDocxExporter;

function documentoPlanejamentoFixture(string $orientacao = 'paisagem'): array
{
    return [
        'titulo_documento' => 'Documento Final do Planejamento Estratégico',
        'plano' => [
            'nome' => 'Plano Estratégico Institucional PGE-MA (Ciclo 2027–2030)',
            'entidade_nome' => 'Procuradoria Geral do Estado do Maranhão',
            'entidade_sigla' => 'PGE-MA',
            'unidade_nome' => 'Procuradoria Geral do Estado do Maranhão (Sede)',
            'unidade_sigla' => 'PGE-MA',
            'periodo_formatado' => '01/01/2027 a 31/12/2030',
            'situacao_ciclo' => 'Planejado',
            'local_emissao' => 'São Luís – MA',
            'ano_emissao' => '2026',
            'gerado_em' => '11/12/2026 10:30',
        ],
        'opcoes' => [
            'orientacao' => $orientacao,
            'incluir_swot' => true,
            'incluir_pestal' => true,
            'incluir_objetivos_metas' => true,
            'incluir_planos_acao' => true,
            'incluir_projetos_estruturantes' => true,
            'incluir_riscos_estrategicos' => true,
        ],
        'totais' => [
            'eixos' => 1,
            'objetivos' => 1,
            'krs' => 1,
            'planos_acao' => 1,
            'unidades_executoras' => 1,
            'entregas_planos' => 10,
            'projetos_estruturantes' => 1,
            'riscos_estrategicos' => 1,
        ],
        'estrutura_capitulos' => [
            [
                'id' => 'cap-1',
                'codigo' => '1',
                'rotulo' => 'CAPÍTULO 01',
                'chave' => 'contextualizacao',
                'titulo' => 'Contextualização e Referencial Estratégico',
                'subsecoes' => [
                    ['id' => 'sec-1-1', 'codigo' => '1.1', 'chave' => 'introducao', 'titulo' => 'Introdução'],
                    ['id' => 'sec-1-2', 'codigo' => '1.2', 'chave' => 'referencial', 'titulo' => 'Referencial Estratégico'],
                ],
            ],
            [
                'id' => 'cap-2',
                'codigo' => '2',
                'rotulo' => 'CAPÍTULO 02',
                'chave' => 'diagnostico',
                'titulo' => 'Diagnóstico Estratégico',
                'subsecoes' => [
                    ['id' => 'sec-2-1', 'codigo' => '2.1', 'chave' => 'swot', 'titulo' => 'Matriz SWOT / FOFA'],
                    ['id' => 'sec-2-2', 'codigo' => '2.2', 'chave' => 'pestal', 'titulo' => 'Diagnóstico Macroambiental (PESTAL)'],
                ],
            ],
            [
                'id' => 'cap-3',
                'codigo' => '3',
                'rotulo' => 'CAPÍTULO 03',
                'chave' => 'arquitetura',
                'titulo' => 'Arquitetura Estratégica, Objetivos e Metas',
                'subsecoes' => [
                    ['id' => 'sec-3-1', 'codigo' => '3.1', 'chave' => 'mapa', 'titulo' => 'Mapa Estratégico'],
                    ['id' => 'sec-3-2', 'codigo' => '3.2', 'chave' => 'objetivos', 'titulo' => 'Plano de Objetivos e Metas'],
                ],
            ],
            [
                'id' => 'cap-4',
                'codigo' => '4',
                'rotulo' => 'CAPÍTULO 04',
                'chave' => 'desdobramento',
                'titulo' => 'Desdobramento Setorial e Projetos Estruturantes',
                'subsecoes' => [
                    ['id' => 'sec-4-1', 'codigo' => '4.1', 'chave' => 'planos', 'titulo' => 'Síntese dos Planos de Ação Setoriais'],
                    ['id' => 'sec-4-2', 'codigo' => '4.2', 'chave' => 'projetos', 'titulo' => 'Projetos Estruturantes e Grupos Transversais'],
                ],
            ],
            [
                'id' => 'cap-5',
                'codigo' => '5',
                'rotulo' => 'CAPÍTULO 05',
                'chave' => 'riscos',
                'titulo' => 'Gestão de Riscos Estratégicos',
                'subsecoes' => [
                    ['id' => 'sec-5-1', 'codigo' => '5.1', 'chave' => 'riscos_panorama', 'titulo' => 'Panorama Consolidado'],
                    ['id' => 'sec-5-2', 'codigo' => '5.2', 'chave' => 'riscos_matriz', 'titulo' => 'Matriz de Riscos'],
                ],
            ],
        ],
        'secoes' => [
            'introducao' => [
                'origem' => 'custom',
                'blocos' => [
                    ['tipo' => 'paragrafo', 'texto' => 'Apresentação institucional da PGE-MA.'],
                    ['tipo' => 'lista', 'itens' => ['Item 1 da lista editorial', 'Item 2 da lista editorial']],
                ],
                'paragrafos' => ['Apresentação institucional da PGE-MA.'],
            ],
            'referencial' => [
                'missao' => 'Representar judicial e extrajudicialmente o Estado.',
                'visao' => 'Ser reconhecida regionalmente como órgão de excelência.',
                'valores' => ['Justiça', 'Transparência'],
                'resultados_institucionais' => ['Arrecadação fiscal otimizada'],
            ],
            'analises' => [
                'possui_swot' => true,
                'swot' => [
                    'forcas' => ['titulo' => 'Forças', 'itens' => ['Equipe qualificada']],
                    'fraquezas' => ['titulo' => 'Fraquezas', 'itens' => ['Orçamento limitado']],
                    'oportunidades' => ['titulo' => 'Oportunidades', 'itens' => ['Transformação digital']],
                    'ameacas' => ['titulo' => 'Ameaças', 'itens' => ['Instabilidade jurisprudencial']],
                ],
                'possui_pestal' => true,
                'pestal' => [
                    ['titulo' => 'Político', 'itens' => ['Diretrizes estaduais']],
                ],
            ],
            'mapa_estrategico' => [
                [
                    'id' => 'e1',
                    'nome' => 'Eixo 1',
                    'qtd_objetivos' => 1,
                    'qtd_krs' => 1,
                    'qtd_entregas' => 10,
                    'objetivos' => [['id' => 'o1', 'nome' => 'O1 — Otimizar arrecadação']],
                ],
            ],
            'plano_objetivos_metas' => [
                [
                    'id' => 'e1',
                    'nome' => 'Eixo 1',
                    'objetivos' => [
                        [
                            'id' => 'o1',
                            'nome' => 'O1 — Otimizar arrecadação',
                            'fundamentacao' => 'Fundamentação estratégica',
                            'qtd_entregas' => 10,
                            'qtd_unidades' => 3,
                            'krs' => [
                                [
                                    'id' => 'kr1',
                                    'nome' => 'KR1 — Aumentar recuperação em 20%',
                                    'fundamentacao' => 'Meta mensurável',
                                    'qtd_entregas' => 10,
                                    'qtd_unidades' => 3,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'sintese_planos_acao' => [
                'resumo' => ['total_planos' => 1, 'total_unidades' => 1, 'total_entregas' => 10],
                'planos' => [
                    [
                        'id' => 'p1',
                        'unidade_sigla' => 'PGAAE',
                        'nome' => 'Plano Setorial PGAAE',
                        'gestor' => 'Bruno Leite',
                        'data_inicio' => '01/01/2026',
                        'data_fim' => '31/12/2030',
                        'qtd_entregas' => 10,
                    ],
                ],
            ],
            'projetos_estruturantes' => [
                'resumo' => ['total_projetos' => 1, 'total_marcos' => 0],
                'projetos' => [
                    [
                        'codigo' => 'GT-01',
                        'titulo' => 'Força-Tarefa Profisco III',
                        'tipo' => 'Estruturante',
                        'objetivo' => 'Modernização tecnológica',
                        'lider' => 'PGAAE',
                        'unidades_participantes' => 'PDA, TI',
                        'krs_vinculados' => 'E1.O1.KR1',
                        'prazo' => '2026–2028',
                        'numero_processo_sei' => 'PGE-PRO-2026/00001',
                    ],
                ],
            ],
            'riscos_estrategicos' => [
                'resumo' => [
                    'total_riscos' => 1,
                    'criticos_altos' => 1,
                    'atuacao_maxima' => 1,
                    'mitigacao_media_pct' => 50.0,
                    'contingencias_alerta' => 0,
                ],
                'riscos' => [
                    [
                        'codigo' => 'R-01',
                        'titulo' => 'Risco de indisponibilidade',
                        'descricao_evento' => 'Falha de integração PJe-SPA',
                        'krs_vinculados' => 'E7.O1.KR1',
                        'nivel_inerente' => 'Crítico',
                        'nivel_residual' => 'Alto',
                        'relevancia' => 'Máxima',
                        'atuacao' => 'Máxima',
                        'responsaveis' => 'PGAAE / TI',
                        'status' => 'Em tratamento',
                        'indice_mitigacao_pct' => 50.0,
                        'qtd_acoes' => 2,
                    ],
                ],
            ],
        ],
    ];
}

describe('DocumentoPlanejamentoDocxExporter - fidelidade Web e integridade OOXML', function () {

    test('gera pacote OOXML válido em paisagem e retrato sem página em branco e sem quebra da divisória', function (string $orientacao, int $pgH) {
        $exporter = new DocumentoPlanejamentoDocxExporter();
        $path = $exporter->exportToTempFile(documentoPlanejamentoFixture($orientacao));

        try {
            expect(is_file($path))->toBeTrue();

            $zip = new ZipArchive();
            expect($zip->open($path))->toBeTrue();

            $parts = [
                '[Content_Types].xml',
                '_rels/.rels',
                'word/_rels/document.xml.rels',
                'word/styles.xml',
                'word/settings.xml',
                'word/header_abnt.xml',
                'word/header_vazio.xml',
                'word/document.xml',
            ];

            foreach ($parts as $part) {
                $content = $zip->getFromName($part);
                expect($content)->toBeString()->not->toBeEmpty();
                $dom = new DOMDocument();
                expect($dom->loadXML($content))->toBeTrue();
            }

            $docXml = (string) $zip->getFromName('word/document.xml');
            $stylesXml = (string) $zip->getFromName('word/styles.xml');
            $headerVazioXml = (string) $zip->getFromName('word/header_vazio.xml');
            $zip->close();

            // Header vazio com altura mínima (1pt) para não empurrar a divisória para baixo
            expect($headerVazioXml)->toContain('w:line="20" w:lineRule="exact"');
            expect($headerVazioXml)->toContain('<w:sz w:val="2"/>');

            // Capa inicia em pgNum=0 (evita página par em branco antes da Folha de Rosto) e Folha de Rosto não reinicia em 1
            expect($docXml)->toContain('<w:pgNumType w:start="0"/>');
            expect($docXml)->not->toContain('<w:pgNumType w:start="1"/>');

            // Divisória de capítulo contém fio horizontal #6C90B8 e barra lateral de roteiro #6C90B8
            expect($docXml)->toContain('w:color="6C90B8"');
            expect($docXml)->toContain('<w:pBdr><w:left w:val="single" w:sz="18" w:space="12" w:color="6C90B8"/></w:pBdr>');

            // Soma das alturas exatas das 3 linhas de cada divisória deve ter folga >= 800 dxa abaixo de pgH
            preg_match_all('/<w:trHeight w:val="(\d+)" w:hRule="exact"\/>/', $docXml, $m);
            $alturas = array_map('intval', $m[1]);
            // Primeiras 3 alturas são da Capa; depois cada divisória tem 1 (fio=40) + 3 (linhas da divisória)
            $somaCapa = $alturas[0] + $alturas[1] + $alturas[2];
            expect($somaCapa)->toBeLessThan($pgH - 2835);

            // Verifica soma das 3 linhas da primeira divisória (row1 antes do fio de 40 dxa + row2 + row3 após)
            $idxFio = array_search(40, $alturas, true);
            expect($idxFio)->not->toBeFalse();
            $somaDivisoria = $alturas[$idxFio - 1] + $alturas[$idxFio + 1] + $alturas[$idxFio + 2];
            expect($somaDivisoria)->toBeLessThan($pgH - 800);

            // Sumário com pontilhado líder e estilos TOC1/TOC2
            expect($docXml)->toContain('<w:tab w:val="right" w:leader="dot"');
            expect($stylesXml)->toContain('w:styleId="TOC1"');
            expect($stylesXml)->toContain('w:styleId="TOC2"');

            // Listas com recuo deslocado (hanging indent)
            expect($docXml)->toContain('w:hanging="280"');

            // Tabelas IBGE com linha escura sob cabeçalho e células ricas em negrito
            expect($docXml)->toContain('<w:tcBorders><w:bottom w:val="single" w:sz="10" w:space="0" w:color="111111"/></w:tcBorders>');
            expect($docXml)->toContain('SEI PGE-PRO-2026/00001');
        } finally {
            @unlink($path);
        }
    })->with([
        ['paisagem', 11906],
        ['retrato', 16838],
    ]);

    test('embute imagem do Mapa Estratégico e renderiza seções de Workshop, Alinhamento e Diagnósticos Realizados', function () {
        $doc = documentoPlanejamentoFixture('retrato');
        $imgPath = base_path('resources/assets/images/mapa_estrategico_pge_ma_2027_2030.png');
        expect(is_file($imgPath))->toBeTrue();

        $doc['estrutura_capitulos'][1]['subsecoes'] = [
            ['id' => 'sec-workshop', 'codigo' => '2.1', 'chave' => 'workshop', 'titulo' => 'Workshop de Planejamento Estratégico'],
            ['id' => 'sec-alinhamento', 'codigo' => '2.2', 'chave' => 'alinhamento', 'titulo' => 'Reuniões de Alinhamento Setorial e Repactuação de Metas'],
            ['id' => 'sec-diagnosticos', 'codigo' => '2.3', 'chave' => 'diagnosticos_realizados', 'titulo' => 'Diagnósticos Realizados'],
        ];
        $doc['secoes']['diagnostico_workshop'] = [
            'origem' => 'cadastrado',
            'blocos' => [
                ['tipo' => 'subtitulo', 'texto' => '2.1.1 Contexto e Propósito Institucional'],
                ['tipo' => 'paragrafo', 'texto' => 'Workshop realizado em 23 de abril de 2025.'],
            ],
            'paragrafos' => ['Workshop realizado em 23 de abril de 2025.'],
        ];
        $doc['secoes']['diagnostico_alinhamento'] = [
            'origem' => 'cadastrado',
            'blocos' => [
                ['tipo' => 'paragrafo', 'texto' => 'Rodadas bilaterais de alinhamento em 2025 e 2026.'],
            ],
            'paragrafos' => ['Rodadas bilaterais de alinhamento em 2025 e 2026.'],
        ];
        $doc['secoes']['mapa_estrategico_imagem'] = [
            'url' => 'assets/images/mapa_estrategico_pge_ma_2027_2030.png',
            'path' => $imgPath,
            'alt' => 'Mapa Estratégico da PGE-MA (2027–2030)',
        ];

        $exporter = new DocumentoPlanejamentoDocxExporter();
        $path = $exporter->exportToTempFile($doc);

        try {
            $zip = new ZipArchive();
            expect($zip->open($path))->toBeTrue();

            $docXml = (string) $zip->getFromName('word/document.xml');
            $relsXml = (string) $zip->getFromName('word/_rels/document.xml.rels');
            $ctXml = (string) $zip->getFromName('[Content_Types].xml');
            $imgBytes = $zip->getFromName('word/media/mapa_estrategico.png');
            $zip->close();

            $dom = new DOMDocument();
            expect($dom->loadXML($docXml))->toBeTrue();
            expect($imgBytes)->toBeString()->not->toBeEmpty();
            expect($ctXml)->toContain('Extension="png"');
            expect($relsXml)->toContain('Target="media/mapa_estrategico.png"');
            expect($docXml)->toContain('<a:blip r:embed="rId6"/>');
            expect($docXml)->toContain('2.1.1 Contexto e Propósito Institucional');
            expect($docXml)->toContain('2.3.1 Matriz SWOT / FOFA');
            expect($docXml)->toContain('2.3.2 Diagnóstico Macroambiental (PESTAL)');
        } finally {
            @unlink($path);
        }
    });
});
