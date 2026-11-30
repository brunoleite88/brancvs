<?php

declare(strict_types=1);

namespace App\V2\Relatorio\DocumentoPlanejamento;

use RuntimeException;
use ZipArchive;

/**
 * Gera arquivo DOCX (OOXML padrão Word) nativo e editável sem dependências externas.
 */
class DocumentoPlanejamentoDocxExporter
{
    private const NS_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * Gera o arquivo temporário .docx e retorna seu caminho absoluto.
     */
    public function exportToTempFile(array $doc): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'petrvs_docx_');
        if ($tempPath === false) {
            throw new RuntimeException('Não foi possível criar arquivo temporário para o DOCX.');
        }

        $docxPath = $tempPath . '.docx';
        @unlink($tempPath);

        $zip = new ZipArchive();
        if ($zip->open($docxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível inicializar pacote OOXML (.docx).');
        }

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('word/_rels/document.xml.rels', $this->buildDocumentRelsXml());
        $zip->addFromString('word/styles.xml', $this->buildStylesXml());
        $zip->addFromString('word/header1.xml', $this->buildHeaderXml($doc));
        $zip->addFromString('word/footer1.xml', $this->buildFooterXml());
        $zip->addFromString('word/document.xml', $this->buildDocumentXml($doc));

        $zip->close();

        return $docxPath;
    }

    private function buildDocumentXml(array $doc): string
    {
        $plano = $doc['plano'];
        $secoes = $doc['secoes'];
        $opcoes = $doc['opcoes'];
        $totais = $doc['totais'];

        $body = '';

        // Capa
        $orgaoLabel = $plano['entidade_nome'] . ($plano['entidade_sigla'] ? " ({$plano['entidade_sigla']})" : '');
        $body .= $this->paragraph($orgaoLabel, ['bold' => true, 'color' => '475569', 'size' => 20, 'spaceAfter' => 160]);
        $body .= $this->paragraph($doc['titulo_documento'], ['style' => 'Title', 'spaceAfter' => 120]);
        $body .= $this->paragraph($plano['nome'], ['style' => 'Subtitle', 'spaceAfter' => 360]);

        $unidadeResp = $plano['unidade_nome']
            ? ($plano['unidade_sigla'] ? "{$plano['unidade_sigla']} – " : '') . $plano['unidade_nome']
            : $plano['entidade_nome'];

        $fichaRows = [
            ['Unidade Responsável', $unidadeResp],
            ['Vigência do Ciclo', "{$plano['periodo_formatado']} ({$plano['situacao_ciclo']})"],
        ];
        if (!empty($plano['planejamento_superior_nome'])) {
            $fichaRows[] = ['Planejamento Superior', $plano['planejamento_superior_nome']];
        }
        $fichaRows[] = ['Estrutura Estratégica', "{$totais['eixos']} eixos temáticos, {$totais['objetivos']} objetivos e {$totais['krs']} KRs"];
        $fichaRows[] = ['Desdobramento Setorial', "{$totais['planos_acao']} planos em {$totais['unidades_executoras']} unidades ({$totais['entregas_planos']} entregas)"];
        if (!empty($opcoes['incluir_projetos_estruturantes'])) {
            $fichaRows[] = ['Projetos Estruturantes', "{$totais['projetos_estruturantes']} projetos estruturantes e grupos transversais"];
        }
        if (!empty($opcoes['incluir_riscos_estrategicos'])) {
            $riscosTot = $totais['riscos_estrategicos'] ?? 0;
            $fichaRows[] = ['Gestão de Riscos', "{$riscosTot} riscos institucionais mapeados"];
        }
        $fichaRows[] = ['Emissão', $plano['gerado_em']];

        $body .= $this->keyValueTable($fichaRows, [3000, 6360]);
        $body .= $this->pageBreak();

        // 1. Introdução
        $body .= $this->heading1('1. Introdução');
        if ($secoes['introducao']['origem'] === 'default') {
            $body .= $this->noteParagraph('Texto institucional padrão aplicado (plano sem texto específico cadastrado).');
        }
        foreach ($secoes['introducao']['paragrafos'] as $p) {
            $body .= $this->bodyParagraph($p);
        }

        // 2. Histórico
        $body .= $this->heading1('2. Histórico Institucional');
        if ($secoes['historico']['origem'] === 'default') {
            $body .= $this->noteParagraph('Texto institucional padrão aplicado (plano sem histórico específico cadastrado).');
        }
        foreach ($secoes['historico']['paragrafos'] as $p) {
            $body .= $this->bodyParagraph($p);
        }

        // 3. Referencial Estratégico
        $body .= $this->heading1('3. Referencial Estratégico');
        $body .= $this->heading2('3.1 Missão');
        $body .= $this->bodyParagraph($secoes['referencial']['missao'] ?: 'Não informada.');
        $body .= $this->heading2('3.2 Visão');
        $body .= $this->bodyParagraph($secoes['referencial']['visao'] ?: 'Não informada.');

        $body .= $this->heading2('3.3 Valores Institucionais');
        $body .= $this->renderBulletList($secoes['referencial']['valores'], 'Não informados.');

        $body .= $this->heading2('3.4 Resultados Institucionais');
        $body .= $this->renderBulletList($secoes['referencial']['resultados_institucionais'], 'Não informados.');

        // 4. Análises Internas e Externas
        if (!empty($opcoes['incluir_swot']) || !empty($opcoes['incluir_pestal'])) {
            $body .= $this->heading1('4. Análises Internas e Externas');

            if (!empty($opcoes['incluir_swot'])) {
                $body .= $this->heading2('4.1 Matriz SWOT / FOFA');
                if ($secoes['analises']['possui_swot']) {
                    $swot = $secoes['analises']['swot'];
                    $body .= $this->dataTable(
                        ['Ambiente Interno', 'Ambiente Externo'],
                        [
                            [
                                $this->formatAnalysisBlockText($swot['forcas']),
                                $this->formatAnalysisBlockText($swot['oportunidades']),
                            ],
                            [
                                $this->formatAnalysisBlockText($swot['fraquezas']),
                                $this->formatAnalysisBlockText($swot['ameacas']),
                            ],
                        ],
                        [4680, 4680]
                    );
                } else {
                    $body .= $this->bodyParagraph('Matriz SWOT / FOFA não registrada para este planejamento.');
                }
            }

            if (!empty($opcoes['incluir_pestal'])) {
                $body .= $this->heading2('4.2 Diagnóstico Macroambiental (PESTAL)');
                if ($secoes['analises']['possui_pestal']) {
                    $pestalRows = [];
                    foreach ($secoes['analises']['pestal'] as $dim) {
                        $texto = !empty($dim['itens']) ? "• " . implode("\n• ", $dim['itens']) : 'Não informado.';
                        $pestalRows[] = [$dim['titulo'], $texto];
                    }
                    $body .= $this->dataTable(['Dimensão', 'Análise Contextual'], $pestalRows, [2400, 6960]);
                } else {
                    $body .= $this->bodyParagraph('Diagnóstico PESTAL não registrado para este planejamento.');
                }
            }
        }

        // 5. Mapa Estratégico
        $body .= $this->heading1('5. Mapa Estratégico');
        if (empty($secoes['mapa_estrategico'])) {
            $body .= $this->bodyParagraph('Nenhum eixo ou objetivo cadastrado neste planejamento.');
        } else {
            foreach ($secoes['mapa_estrategico'] as $eixo) {
                $body .= $this->heading2($eixo['nome']);
                $body .= $this->noteParagraph("{$eixo['qtd_objetivos']} objetivos · {$eixo['qtd_krs']} KRs · {$eixo['qtd_entregas']} entregas vinculadas");
                $nomesObj = array_map(fn(array $o) => $o['nome'], $eixo['objetivos']);
                $body .= $this->renderBulletList($nomesObj, 'Sem objetivos vinculados.');
            }
        }

        // 6. Plano de Objetivos e Metas
        if (!empty($opcoes['incluir_objetivos_metas'])) {
            $body .= $this->heading1('6. Plano de Objetivos e Metas');
            if (empty($secoes['plano_objetivos_metas'])) {
                $body .= $this->bodyParagraph('Sem objetivos e metas registrados.');
            } else {
                foreach ($secoes['plano_objetivos_metas'] as $eixo) {
                    $body .= $this->heading2($eixo['nome']);
                    $rows = [];
                    foreach ($eixo['objetivos'] as $obj) {
                        $textoObj = $obj['nome'];
                        if (!empty($obj['fundamentacao'])) {
                            $textoObj .= "\nFundamentação: {$obj['fundamentacao']}";
                        }
                        $rows[] = [$textoObj, (string) $obj['qtd_entregas'], (string) $obj['qtd_unidades']];
                        foreach ($obj['krs'] as $kr) {
                            $textoKr = "↳ {$kr['nome']}";
                            if (!empty($kr['fundamentacao'])) {
                                $textoKr .= "\n    {$kr['fundamentacao']}";
                            }
                            $rows[] = [$textoKr, (string) $kr['qtd_entregas'], (string) $kr['qtd_unidades']];
                        }
                    }
                    $body .= $this->dataTable(['Objetivo Estratégico / Meta (KR)', 'Entregas', 'Unidades'], $rows, [6960, 1200, 1200]);
                }
            }
        }

        // 7. Síntese de Planos de Ação
        if (!empty($opcoes['incluir_planos_acao'])) {
            $body .= $this->heading1('7. Síntese dos Planos de Ação Setoriais');
            $resumo = $secoes['sintese_planos_acao']['resumo'];
            $body .= $this->bodyParagraph(
                "Total consolidado: {$resumo['total_planos']} planos de ação setoriais distribuídos em {$resumo['total_unidades']} unidades, somando {$resumo['total_entregas']} entregas."
            );

            $planos = $secoes['sintese_planos_acao']['planos'];
            if (!empty($planos)) {
                $rows = [];
                foreach ($planos as $pl) {
                    $rows[] = [
                        $pl['unidade_sigla'],
                        $pl['nome'],
                        $pl['gestor'],
                        "{$pl['data_inicio']} a {$pl['data_fim']}",
                        (string) $pl['qtd_entregas'],
                    ];
                }
                $body .= $this->dataTable(
                    ['Unidade', 'Plano de Ação', 'Gestor', 'Vigência', 'Entregas'],
                    $rows,
                    [1000, 3460, 2000, 1900, 1000]
                );
            } else {
                $body .= $this->bodyParagraph('Nenhum plano de ação setorial vinculado a este planejamento.');
            }
        }

        // 8. Projetos Estruturantes
        if (!empty($opcoes['incluir_projetos_estruturantes'])) {
            $body .= $this->heading1('8. Projetos Estruturantes e Grupos Transversais');
            $projSec = $secoes['projetos_estruturantes'];
            $resProj = $projSec['resumo'];
            $body .= $this->bodyParagraph(
                "Total consolidado: {$resProj['total_projetos']} projetos estruturantes e grupos transversais vinculados ao ciclo, totalizando {$resProj['total_marcos']} marcos/entregáveis mapeados."
            );

            if (!empty($projSec['projetos'])) {
                $rows = [];
                foreach ($projSec['projetos'] as $pr) {
                    $desc = "{$pr['titulo']}\n({$pr['tipo']})";
                    if (!empty($pr['objetivo'])) {
                        $desc .= "\n{$pr['objetivo']}";
                    }
                    $resp = "Líder: {$pr['lider']}\nParticipantes: {$pr['unidades_participantes']}";
                    $krsPrazo = "KRs: {$pr['krs_vinculados']}\nHorizonte: {$pr['prazo']}";
                    $rows[] = [$pr['codigo'], $desc, $resp, $krsPrazo];
                }
                $body .= $this->dataTable(
                    ['Código', 'Projeto / Objetivo', 'Líder e Participantes', 'KRs e Horizonte'],
                    $rows,
                    [900, 4260, 2200, 2000]
                );
            } else {
                $body .= $this->bodyParagraph('Nenhum projeto estruturante vinculado a este planejamento.');
            }
        }

        if (!empty($opcoes['incluir_riscos_estrategicos']) && !empty($secoes['riscos_estrategicos'])) {
            $body .= $this->heading1('9. Matriz e Gestão de Riscos Estratégicos');
            $riscosSec = $secoes['riscos_estrategicos'];
            $resRisco = $riscosSec['resumo'];
            $mitStr = $resRisco['mitigacao_media_pct'] !== null
                ? number_format((float) $resRisco['mitigacao_media_pct'], 1, ',', '.') . '%'
                : 'Sem ações vinculadas';
            $body .= $this->bodyParagraph(
                "Total consolidado: {$resRisco['total_riscos']} riscos ativos ({$resRisco['criticos_altos']} críticos/altos, {$resRisco['atuacao_maxima']} em atuação máxima), mitigação média real de {$mitStr} e {$resRisco['contingencias_alerta']} contingência(s) em alerta/acionada(s)."
            );

            if (!empty($riscosSec['riscos'])) {
                $rows = [];
                foreach ($riscosSec['riscos'] as $rk) {
                    $desc = "{$rk['titulo']}\n{$rk['descricao_evento']}";
                    if ($rk['krs_vinculados'] !== '—') {
                        $desc .= "\nKRs/Objetivos: {$rk['krs_vinculados']}";
                    }
                    $classif = "{$rk['nivel_inerente']} (Res.: {$rk['nivel_residual']})\nRel.: {$rk['relevancia']} · At.: {$rk['atuacao']}";
                    $mitVal = $rk['indice_mitigacao_pct'] !== null
                        ? number_format((float) $rk['indice_mitigacao_pct'], 1, ',', '.') . "% ({$rk['qtd_acoes']} ações)"
                        : "— ({$rk['qtd_acoes']} ações)";
                    $rows[] = [$rk['codigo'], $desc, $classif, "{$rk['responsaveis']}\n{$rk['status']}", $mitVal];
                }
                $body .= $this->dataTable(
                    ['Código', 'Risco / KRs Expostos', 'Classificação', 'Responsáveis / Status', 'Mitigação'],
                    $rows,
                    [800, 3860, 1900, 1500, 1300]
                );
            } else {
                $body .= $this->bodyParagraph('Nenhum risco estratégico mapeado para este ciclo.');
            }
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="' . self::NS_W . '" xmlns:r="' . self::NS_R . '">'
            . '<w:body>'
            . $body
            . '<w:sectPr>'
            . '<w:headerReference w:type="default" r:id="rId2"/>'
            . '<w:footerReference w:type="default" r:id="rId3"/>'
            . '<w:pgSz w:w="11906" w:h="16838"/>'
            . '<w:pgMar w:top="1247" w:right="1020" w:bottom="1134" w:left="1020" w:header="709" w:footer="709" w:gutter="0"/>'
            . '<w:titlePg/>'
            . '</w:sectPr>'
            . '</w:body></w:document>';
    }

    private function formatAnalysisBlockText(array $bloco): string
    {
        $titulo = $bloco['titulo'];
        if (empty($bloco['itens'])) {
            return "{$titulo}\nNão informado.";
        }
        return "{$titulo}\n• " . implode("\n• ", $bloco['itens']);
    }

    private function renderBulletList(array $items, string $emptyText): string
    {
        if (empty($items)) {
            return $this->bodyParagraph($emptyText);
        }
        $xml = '';
        foreach ($items as $item) {
            $xml .= $this->paragraph("• {$item}", ['leftIndent' => 360, 'spaceAfter' => 80, 'size' => 20]);
        }
        return $xml;
    }

    private function heading1(string $text): string
    {
        return $this->paragraph($text, ['style' => 'Heading1', 'spaceBefore' => 260, 'spaceAfter' => 120]);
    }

    private function heading2(string $text): string
    {
        return $this->paragraph($text, ['style' => 'Heading2', 'spaceBefore' => 180, 'spaceAfter' => 80]);
    }

    private function bodyParagraph(string $text): string
    {
        return $this->paragraph($text, ['spaceAfter' => 120, 'size' => 20]);
    }

    private function noteParagraph(string $text): string
    {
        return $this->paragraph($text, ['italic' => true, 'color' => '64748B', 'size' => 18, 'spaceAfter' => 100]);
    }

    private function pageBreak(): string
    {
        return '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
    }

    private function paragraph(string $text, array $opts = []): string
    {
        $pPr = '';
        if (!empty($opts['style'])) {
            $pPr .= '<w:pStyle w:val="' . $this->esc($opts['style']) . '"/>';
        }
        if (isset($opts['spaceBefore']) || isset($opts['spaceAfter'])) {
            $before = (int) ($opts['spaceBefore'] ?? 0);
            $after = (int) ($opts['spaceAfter'] ?? 80);
            $pPr .= "<w:spacing w:before=\"{$before}\" w:after=\"{$after}\" w:line=\"276\" w:lineRule=\"auto\"/>";
        }
        if (!empty($opts['leftIndent'])) {
            $indent = (int) $opts['leftIndent'];
            $pPr .= "<w:ind w:left=\"{$indent}\"/>";
        }

        $rPr = '';
        if (!empty($opts['bold'])) {
            $rPr .= '<w:b/>';
        }
        if (!empty($opts['italic'])) {
            $rPr .= '<w:i/>';
        }
        if (!empty($opts['color'])) {
            $rPr .= '<w:color w:val="' . $this->esc($opts['color']) . '"/>';
        }
        if (!empty($opts['size'])) {
            $sz = (int) $opts['size'];
            $rPr .= "<w:sz w:val=\"{$sz}\"/><w:szCs w:val=\"{$sz}\"/>";
        }

        $runsXml = $this->buildMultilineRuns($text, $rPr);

        return '<w:p>'
            . ($pPr !== '' ? "<w:pPr>{$pPr}</w:pPr>" : '')
            . $runsXml
            . '</w:p>';
    }

    private function buildMultilineRuns(string $text, string $rPr): string
    {
        $lines = preg_split("/\r\n|\n|\r/", $text) ?: [''];
        $xml = '';
        $rPrTag = $rPr !== '' ? "<w:rPr>{$rPr}</w:rPr>" : '';

        foreach ($lines as $idx => $line) {
            if ($idx > 0) {
                $xml .= '<w:r><w:br/></w:r>';
            }
            $xml .= "<w:r>{$rPrTag}<w:t xml:space=\"preserve\">" . $this->esc($line) . '</w:t></w:r>';
        }

        return $xml;
    }

    private function keyValueTable(array $rows, array $widths): string
    {
        $trs = '';
        foreach ($rows as $row) {
            $trs .= '<w:tr>'
                . $this->tableCell((string) $row[0], $widths[0], true, 'F8FAFC')
                . $this->tableCell((string) $row[1], $widths[1], false, null)
                . '</w:tr>';
        }
        return $this->wrapTable($trs, $widths);
    }

    private function dataTable(array $headers, array $rows, array $widths): string
    {
        $headerCells = '';
        foreach ($headers as $i => $h) {
            $headerCells .= $this->tableCell((string) $h, $widths[$i] ?? 2000, true, 'F1F5F9');
        }
        $trs = "<w:tr><w:trPr><w:tblHeader/></w:trPr>{$headerCells}</w:tr>";

        foreach ($rows as $row) {
            $cells = '';
            foreach ($row as $i => $val) {
                $cells .= $this->tableCell((string) $val, $widths[$i] ?? 2000, false, null);
            }
            $trs .= "<w:tr>{$cells}</w:tr>";
        }

        return $this->wrapTable($trs, $widths);
    }

    private function tableCell(string $text, int $width, bool $bold, ?string $shading): string
    {
        $shd = $shading ? "<w:shd w:val=\"clear\" w:color=\"auto\" w:fill=\"{$shading}\"/>" : '';
        $p = $this->paragraph($text, [
            'bold' => $bold,
            'size' => 18,
            'spaceBefore' => 40,
            'spaceAfter' => 40,
        ]);

        return "<w:tc><w:tcPr><w:tcW w:w=\"{$width}\" w:type=\"dxa\"/>{$shd}</w:tcPr>{$p}</w:tc>";
    }

    private function wrapTable(string $rowsXml, array $widths): string
    {
        $totalWidth = array_sum($widths);
        $grid = '';
        foreach ($widths as $w) {
            $grid .= "<w:gridCol w:w=\"{$w}\"/>";
        }

        return '<w:tbl><w:tblPr>'
            . "<w:tblW w:w=\"{$totalWidth}\" w:type=\"dxa\"/>"
            . '<w:tblBorders>'
            . '<w:top w:val="single" w:sz="4" w:space="0" w:color="CBD5E1"/>'
            . '<w:left w:val="single" w:sz="4" w:space="0" w:color="CBD5E1"/>'
            . '<w:bottom w:val="single" w:sz="4" w:space="0" w:color="CBD5E1"/>'
            . '<w:right w:val="single" w:sz="4" w:space="0" w:color="CBD5E1"/>'
            . '<w:insideH w:val="single" w:sz="4" w:space="0" w:color="E2E8F0"/>'
            . '<w:insideV w:val="single" w:sz="4" w:space="0" w:color="E2E8F0"/>'
            . '</w:tblBorders>'
            . '<w:tblCellMar><w:top w:w="70" w:type="dxa"/><w:left w:w="100" w:type="dxa"/><w:bottom w:w="70" w:type="dxa"/><w:right w:w="100" w:type="dxa"/></w:tblCellMar>'
            . "</w:tblPr><w:tblGrid>{$grid}</w:tblGrid>{$rowsXml}</w:tbl>"
            . '<w:p><w:pPr><w:spacing w:before="0" w:after="100"/></w:pPr></w:p>';
    }

    private function buildHeaderXml(array $doc): string
    {
        $sigla = $doc['plano']['entidade_sigla'] ?: $doc['plano']['entidade_nome'];
        $texto = "{$sigla} — {$doc['plano']['nome']}";

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:hdr xmlns:w="' . self::NS_W . '">'
            . '<w:p><w:pPr><w:jc w:val="right"/></w:pPr>'
            . '<w:r><w:rPr><w:color w:val="64748B"/><w:sz w:val="16"/></w:rPr>'
            . '<w:t xml:space="preserve">' . $this->esc($texto) . '</w:t></w:r></w:p></w:hdr>';
    }

    private function buildFooterXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:ftr xmlns:w="' . self::NS_W . '">'
            . '<w:p><w:pPr><w:jc w:val="right"/></w:pPr>'
            . '<w:r><w:rPr><w:color w:val="64748B"/><w:sz w:val="16"/></w:rPr><w:t xml:space="preserve">Documento Final do Planejamento Estratégico   |   Página </w:t></w:r>'
            . '<w:r><w:fldChar w:fldCharType="begin"/></w:r>'
            . '<w:r><w:instrText xml:space="preserve"> PAGE </w:instrText></w:r>'
            . '<w:r><w:fldChar w:fldCharType="separate"/></w:r>'
            . '<w:r><w:rPr><w:color w:val="64748B"/><w:sz w:val="16"/></w:rPr><w:t>1</w:t></w:r>'
            . '<w:r><w:fldChar w:fldCharType="end"/></w:r>'
            . '</w:p></w:ftr>';
    }

    private function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:styles xmlns:w="' . self::NS_W . '">'
            . '<w:docDefaults><w:rPrDefault><w:rPr>'
            . '<w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Calibri"/>'
            . '<w:color w:val="1F2937"/><w:sz w:val="20"/><w:szCs w:val="20"/>'
            . '</w:rPr></w:rPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:rPr><w:b/><w:color w:val="0F172A"/><w:sz w:val="44"/><w:szCs w:val="44"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Subtitle"><w:name w:val="Subtitle"/><w:rPr><w:b/><w:color w:val="1351B4"/><w:sz w:val="26"/><w:szCs w:val="26"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:pBdr><w:bottom w:val="single" w:sz="12" w:space="4" w:color="1351B4"/></w:pBdr><w:outlineLvl w:val="0"/></w:pPr><w:rPr><w:b/><w:color w:val="0F172A"/><w:sz w:val="28"/><w:szCs w:val="28"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:outlineLvl w:val="1"/></w:pPr><w:rPr><w:b/><w:color w:val="1351B4"/><w:sz w:val="22"/><w:szCs w:val="22"/></w:rPr></w:style>'
            . '</w:styles>';
    }

    private function buildContentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            . '<Override PartName="/word/header1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>'
            . '<Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/>'
            . '</Types>';
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>';
    }

    private function buildDocumentRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header1.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/>'
            . '</Relationships>';
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }
}
