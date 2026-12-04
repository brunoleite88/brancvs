<?php

declare(strict_types=1);

namespace App\V2\Relatorio\DocumentoPlanejamento;

use RuntimeException;
use ZipArchive;

/**
 * Gera arquivo DOCX (OOXML padrão Word) em formatação ABNT com sumário automático e divisórias por capítulo.
 */
class DocumentoPlanejamentoDocxExporter
{
    private const NS_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const COR_DIVISORIA = '0F2B4C';
    private const A4_W_DXA = 11906;
    private const A4_H_DXA = 16838;
    private const MARGEM_3CM_DXA = 1701;
    private const MARGEM_2CM_DXA = 1134;
    private const LARGURA_UTIL_DXA = 9071; // 11906 - 1701 - 1134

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
        $zip->addFromString('word/settings.xml', $this->buildSettingsXml());
        $zip->addFromString('word/header_abnt.xml', $this->buildHeaderAbntXml());
        $zip->addFromString('word/header_vazio.xml', $this->buildHeaderVazioXml());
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
        $capitulos = $doc['estrutura_capitulos'] ?? [];
        $layout = $this->resolverLayout($opcoes);
        $orgaoUpper = mb_strtoupper((string) $plano['entidade_nome'], 'UTF-8');
        $orgaoComSigla = $orgaoUpper . (!empty($plano['entidade_sigla']) ? " ({$plano['entidade_sigla']})" : '');
        $localUpper = mb_strtoupper((string) ($plano['local_emissao'] ?? 'BRASIL'), 'UTF-8');
        $anoEmissao = (string) ($plano['ano_emissao'] ?? date('Y'));
        $fonteRodape = 'Fonte: ' . ($plano['entidade_sigla'] ?: $plano['entidade_nome']) . " / SIGMA ({$anoEmissao}).";

        $body = '';

        // 1. CAPA (sem numeração visível, sem contagem ABNT)
        $body .= $this->buildCapaSection($doc, $orgaoComSigla, $localUpper, $anoEmissao, $layout);

        // 2. FOLHA DE ROSTO / FICHA TÉCNICA (inicia contagem = 1, numeração oculta)
        $body .= $this->buildFolhaRostoSection($doc, $orgaoComSigla, $plano, $opcoes, $secoes, $totais, $localUpper, $anoEmissao, $layout);

        // 3. SUMÁRIO (NBR 6027 — atualização automática no Word via TOC field, numeração oculta)
        $body .= $this->buildSumarioSection($capitulos, $layout);

        // 4. CAPÍTULOS COM PÁGINA DIVISÓRIA COLORIDA + CORPO ABNT
        $quadroNum = 0;
        $tabelaNum = 0;

        foreach ($capitulos as $idxCap => $cap) {
            $body .= $this->buildDivisoriaCapituloSection($doc, $cap, $orgaoComSigla, $layout);

            $subsByChave = [];
            foreach ($cap['subsecoes'] as $sub) {
                $subsByChave[$sub['chave']] = $sub;
            }

            if ($cap['chave'] === 'contextualizacao') {
                $body .= $this->buildCapituloContextualizacao($subsByChave, $secoes);
            } elseif ($cap['chave'] === 'diagnostico') {
                $body .= $this->buildCapituloDiagnostico($subsByChave, $secoes, $fonteRodape, $quadroNum, $layout['larguraUtil']);
            } elseif ($cap['chave'] === 'arquitetura') {
                $body .= $this->buildCapituloArquitetura($subsByChave, $secoes, $totais, $fonteRodape, $tabelaNum, $layout['larguraUtil']);
            } elseif ($cap['chave'] === 'desdobramento') {
                $body .= $this->buildCapituloDesdobramento($subsByChave, $secoes, $fonteRodape, $tabelaNum, $quadroNum, $layout['larguraUtil']);
            } elseif ($cap['chave'] === 'riscos') {
                $body .= $this->buildCapituloRiscos($subsByChave, $secoes, $fonteRodape, $tabelaNum, $quadroNum, $layout['larguraUtil']);
            }

            $isUltimo = ($idxCap === count($capitulos) - 1);
            if (!$isUltimo) {
                $body .= $this->sectionBreakParagraph($this->sectPrAbntNumerado($layout));
            }
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="' . self::NS_W . '" xmlns:r="' . self::NS_R . '">'
            . '<w:body>'
            . $body
            . $this->sectPrAbntNumerado($layout)
            . '</w:body></w:document>';
    }

    private function resolverLayout(array $opcoes): array
    {
        $paisagem = (($opcoes['orientacao'] ?? 'paisagem') === 'paisagem');
        $pgW = $paisagem ? self::A4_H_DXA : self::A4_W_DXA;
        $pgH = $paisagem ? self::A4_W_DXA : self::A4_H_DXA;

        return [
            'paisagem' => $paisagem,
            'pgW' => $pgW,
            'pgH' => $pgH,
            'orientAttr' => $paisagem ? ' w:orient="landscape"' : '',
            'larguraUtil' => $pgW - self::MARGEM_3CM_DXA - self::MARGEM_2CM_DXA,
        ];
    }

    private function scaleWidths(array $portraitWidths, int $larguraUtil): array
    {
        if ($larguraUtil === self::LARGURA_UTIL_DXA) {
            return $portraitWidths;
        }
        $baseTotal = array_sum($portraitWidths) ?: self::LARGURA_UTIL_DXA;
        $scaled = [];
        $count = count($portraitWidths);
        $acumulado = 0;
        foreach ($portraitWidths as $i => $w) {
            if ($i === $count - 1) {
                $scaled[] = max(600, $larguraUtil - $acumulado);
            } else {
                $val = (int) round(($w / $baseTotal) * $larguraUtil);
                $scaled[] = $val;
                $acumulado += $val;
            }
        }
        return $scaled;
    }

    private function buildCapaSection(array $doc, string $orgaoComSigla, string $localUpper, string $anoEmissao, array $layout): string
    {
        $paisagem = $layout['paisagem'];
        $plano = $doc['plano'];
        $xml = $this->paragraph($orgaoComSigla, [
            'bold' => true,
            'size' => 24,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => 80,
            'line' => 276,
        ]);

        if (!empty($plano['unidade_nome'])) {
            $unidadeLabel = ($plano['unidade_sigla'] ? "{$plano['unidade_sigla']} – " : '') . $plano['unidade_nome'];
            $xml .= $this->paragraph($unidadeLabel, [
                'size' => 22,
                'align' => 'center',
                'spaceBefore' => 0,
                'spaceAfter' => $paisagem ? 900 : 2400,
                'line' => 276,
            ]);
        } else {
            $xml .= $this->paragraph('', ['spaceAfter' => $paisagem ? 900 : 2400]);
        }

        $xml .= $this->paragraph(mb_strtoupper($doc['titulo_documento'], 'UTF-8'), [
            'bold' => true,
            'size' => 32,
            'align' => 'center',
            'spaceBefore' => $paisagem ? 200 : 400,
            'spaceAfter' => 200,
            'line' => 320,
        ]);
        $xml .= $this->paragraph($plano['nome'], [
            'bold' => true,
            'size' => 26,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => $paisagem ? 1200 : 3600,
            'line' => 300,
        ]);

        $xml .= $this->paragraph($localUpper, [
            'size' => 24,
            'align' => 'center',
            'spaceBefore' => $paisagem ? 200 : 600,
            'spaceAfter' => 60,
            'line' => 276,
        ]);
        $xml .= $this->paragraph($anoEmissao, [
            'size' => 24,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => 0,
            'line' => 276,
        ]);

        return $xml . $this->sectionBreakParagraph($this->sectPrAbntSemNumero($layout));
    }

    private function buildFolhaRostoSection(
        array $doc,
        string $orgaoComSigla,
        array $plano,
        array $opcoes,
        array $secoes,
        array $totais,
        string $localUpper,
        string $anoEmissao,
        array $layout
    ): string {
        $paisagem = $layout['paisagem'];
        $xml = $this->paragraph($orgaoComSigla, [
            'bold' => true,
            'size' => 24,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => $paisagem ? 420 : 1400,
            'line' => 276,
        ]);

        $xml .= $this->paragraph(mb_strtoupper($doc['titulo_documento'], 'UTF-8'), [
            'bold' => true,
            'size' => 28,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => 100,
            'line' => 300,
        ]);
        $xml .= $this->paragraph($plano['nome'], [
            'bold' => true,
            'size' => 24,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => $paisagem ? 260 : 600,
            'line' => 280,
        ]);

        $entSigla = !empty($plano['entidade_sigla']) ? " ({$plano['entidade_sigla']})" : '';
        $notaNatureza = "Documento oficial consolidador do Planejamento Estratégico Institucional da {$plano['entidade_nome']}{$entSigla}, reunindo contextualização histórica, referencial estratégico, diagnóstico situacional, arquitetura de objetivos e resultados-chave, desdobramento tático-operacional, projetos estruturantes e matriz de riscos para o ciclo {$plano['periodo_formatado']}.";
        $xml .= $this->paragraph($notaNatureza, [
            'size' => 20,
            'leftIndent' => $paisagem ? 6237 : 3969,
            'align' => 'both',
            'spaceBefore' => $paisagem ? 80 : 200,
            'spaceAfter' => $paisagem ? 260 : 600,
            'line' => 250,
        ]);

        $xml .= $this->paragraph('FICHA TÉCNICA DO PLANEJAMENTO', [
            'bold' => true,
            'size' => 20,
            'align' => 'left',
            'spaceBefore' => 80,
            'spaceAfter' => 80,
            'line' => 240,
        ]);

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
        $fichaRows[] = ['Estrutura Estratégica', "{$totais['eixos']} eixos temáticos, {$totais['objetivos']} objetivos estratégicos e {$totais['krs']} resultados-chave (KRs)"];
        $fichaRows[] = ['Desdobramento Setorial', "{$totais['planos_acao']} planos de ação em {$totais['unidades_executoras']} unidades ({$totais['entregas_planos']} entregas registradas)"];
        if (!empty($opcoes['incluir_projetos_estruturantes'])) {
            $fichaRows[] = ['Projetos Estruturantes', "{$totais['projetos_estruturantes']} projetos estruturantes e grupos transversais vinculados"];
        }
        if (!empty($opcoes['incluir_riscos_estrategicos'])) {
            $riscosTot = $totais['riscos_estrategicos'] ?? 0;
            $critAltos = $secoes['riscos_estrategicos']['resumo']['criticos_altos'] ?? 0;
            $fichaRows[] = ['Gestão de Riscos', "{$riscosTot} riscos institucionais mapeados ({$critAltos} críticos/altos)"];
        }
        $fichaRows[] = ['Data e Hora de Emissão', $plano['gerado_em']];

        $xml .= $this->keyValueTable($fichaRows, $this->scaleWidths([2900, self::LARGURA_UTIL_DXA - 2900], $layout['larguraUtil']));

        $xml .= $this->paragraph($localUpper, [
            'size' => 24,
            'align' => 'center',
            'spaceBefore' => $paisagem ? 260 : 800,
            'spaceAfter' => 60,
            'line' => 276,
        ]);
        $xml .= $this->paragraph($anoEmissao, [
            'size' => 24,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => 0,
            'line' => 276,
        ]);

        // Folha de Rosto inicia a contagem ABNT (= página 1)
        return $xml . $this->sectionBreakParagraph($this->sectPrAbntSemNumero($layout, 1));
    }

    private function buildSumarioSection(array $capitulos, array $layout): string
    {
        $paisagem = $layout['paisagem'];
        $xml = $this->paragraph('SUMÁRIO', [
            'bold' => true,
            'size' => 24,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => $paisagem ? 220 : 400,
            'line' => 276,
        ]);

        $fallbackRows = '';
        foreach ($capitulos as $cap) {
            $capTit = "{$cap['codigo']} " . mb_strtoupper((string) $cap['titulo'], 'UTF-8');
            $fallbackRows .= $this->paragraph($capTit, [
                'bold' => true,
                'size' => 24,
                'align' => 'left',
                'spaceBefore' => $paisagem ? 100 : 160,
                'spaceAfter' => 40,
                'line' => 280,
            ]);
            foreach ($cap['subsecoes'] as $sub) {
                $fallbackRows .= $this->paragraph("{$sub['codigo']} {$sub['titulo']}", [
                    'size' => 24,
                    'leftIndent' => 450,
                    'align' => 'left',
                    'spaceBefore' => 20,
                    'spaceAfter' => 20,
                    'line' => 280,
                ]);
            }
        }

        // Campo nativo TOC do Word: o Word recalcula paginação exata automaticamente ao abrir (<w:updateFields w:val="true"/>)
        $xml .= '<w:p><w:r><w:fldChar w:fldCharType="begin" w:dirty="true"/></w:r>'
            . '<w:r><w:instrText xml:space="preserve"> TOC \o "1-2" \h \z \u </w:instrText></w:r>'
            . '<w:r><w:fldChar w:fldCharType="separate"/></w:r></w:p>'
            . $fallbackRows
            . '<w:p><w:r><w:fldChar w:fldCharType="end"/></w:r></w:p>';

        return $xml . $this->sectionBreakParagraph($this->sectPrAbntSemNumero($layout));
    }

    private function buildDivisoriaCapituloSection(array $doc, array $cap, string $orgaoComSigla, array $layout): string
    {
        $paisagem = $layout['paisagem'];
        $topText = "{$orgaoComSigla}\n\n{$cap['rotulo']}";
        $pTop = $this->paragraph($topText, [
            'bold' => true,
            'color' => 'B8CCE0',
            'size' => 22,
            'align' => 'left',
            'spaceBefore' => $paisagem ? 160 : 400,
            'spaceAfter' => $paisagem ? 100 : 200,
            'line' => 300,
        ]);

        $pTitulo = $this->paragraph("{$cap['codigo']} " . mb_strtoupper((string) $cap['titulo'], 'UTF-8'), [
            'style' => 'ChapterDividerTitle',
            'bold' => true,
            'color' => 'FFFFFF',
            'size' => $paisagem ? 44 : 48,
            'align' => 'left',
            'spaceBefore' => 120,
            'spaceAfter' => $paisagem ? 240 : 400,
            'line' => 290,
        ]);

        $roteiroLines = "SEÇÕES DO CAPÍTULO\n";
        foreach ($cap['subsecoes'] as $sub) {
            $roteiroLines .= "{$sub['codigo']} {$sub['titulo']}\n";
        }
        $pRoteiro = $this->paragraph(rtrim($roteiroLines), [
            'color' => 'EEF4FA',
            'size' => 24,
            'leftIndent' => 340,
            'align' => 'left',
            'spaceBefore' => 120,
            'spaceAfter' => 120,
            'line' => 340,
        ]);

        $pRodape = $this->paragraph("{$doc['titulo_documento']} — {$doc['plano']['nome']}", [
            'color' => 'B8CCE0',
            'size' => 19,
            'align' => 'left',
            'spaceBefore' => 120,
            'spaceAfter' => 0,
            'line' => 276,
        ]);

        $shd = '<w:shd w:val="clear" w:color="auto" w:fill="' . self::COR_DIVISORIA . '"/>';
        $padTop = $paisagem ? 900 : 1400;
        $padBot = $paisagem ? 800 : 1200;
        $margensCelula = "<w:tcMar><w:top w:w=\"{$padTop}\" w:type=\"dxa\"/><w:left w:w=\"1400\" w:type=\"dxa\"/><w:bottom w:w=\"{$padBot}\" w:type=\"dxa\"/><w:right w:w=\"1400\" w:type=\"dxa\"/></w:tcMar>";
        $larg = $layout['pgW'];

        $h1 = $paisagem ? 2100 : 3200;
        $h2 = $paisagem ? 6400 : 10200;
        $h3 = $paisagem ? 1700 : 2400;

        $row1 = "<w:tr><w:trPr><w:trHeight w:val=\"{$h1}\" w:hRule=\"atLeast\"/></w:trPr>"
            . "<w:tc><w:tcPr><w:tcW w:w=\"{$larg}\" w:type=\"dxa\"/>{$shd}{$margensCelula}<w:vAlign w:val=\"top\"/></w:tcPr>{$pTop}</w:tc></w:tr>";
        $row2 = "<w:tr><w:trPr><w:trHeight w:val=\"{$h2}\" w:hRule=\"atLeast\"/></w:trPr>"
            . "<w:tc><w:tcPr><w:tcW w:w=\"{$larg}\" w:type=\"dxa\"/>{$shd}{$margensCelula}<w:vAlign w:val=\"center\"/></w:tcPr>{$pTitulo}{$pRoteiro}</w:tc></w:tr>";
        $row3 = "<w:tr><w:trPr><w:trHeight w:val=\"{$h3}\" w:hRule=\"atLeast\"/></w:trPr>"
            . "<w:tc><w:tcPr><w:tcW w:w=\"{$larg}\" w:type=\"dxa\"/>{$shd}{$margensCelula}<w:vAlign w:val=\"bottom\"/></w:tcPr>{$pRodape}</w:tc></w:tr>";

        $tabelaFull = '<w:tbl><w:tblPr>'
            . "<w:tblW w:w=\"{$larg}\" w:type=\"dxa\"/>"
            . '<w:tblBorders><w:top w:val="none"/><w:left w:val="none"/><w:bottom w:val="none"/><w:right w:val="none"/><w:insideH w:val="none"/><w:insideV w:val="none"/></w:tblBorders>'
            . "</w:tblPr><w:tblGrid><w:gridCol w:w=\"{$larg}\"/></w:tblGrid>{$row1}{$row2}{$row3}</w:tbl>";

        return $tabelaFull . $this->sectionBreakParagraph($this->sectPrDivisoria($layout));
    }

    private function buildCapituloContextualizacao(array $subs, array $secoes): string
    {
        $xml = '';
        $editorialDefs = [
            [
                'chave' => 'introducao',
                'primeira' => true,
                'nota' => 'Texto institucional padrão aplicado (plano sem texto específico cadastrado).',
            ],
            [
                'chave' => 'historico',
                'primeira' => false,
                'nota' => 'Texto institucional padrão aplicado (plano sem histórico específico cadastrado).',
            ],
            [
                'chave' => 'infraestrutura',
                'primeira' => false,
                'nota' => 'Texto institucional padrão aplicado (plano sem infraestrutura física específica cadastrada).',
            ],
        ];

        foreach ($editorialDefs as $def) {
            $sub = $subs[$def['chave']] ?? null;
            $sec = $secoes[$def['chave']] ?? null;
            if ($sub && is_array($sec)) {
                $xml .= $this->renderEditorialSection($sub, $sec, $def['nota'], $def['primeira']);
            }
        }

        $subRef = $subs['referencial'];
        $xml .= $this->heading2("{$subRef['codigo']} {$subRef['titulo']}");
        $xml .= $this->heading3("{$subRef['codigo']}.1 Missão");
        $xml .= $this->bodyParagraph($secoes['referencial']['missao'] ?: 'Não informada.');

        $xml .= $this->heading3("{$subRef['codigo']}.2 Visão");
        $xml .= $this->bodyParagraph($secoes['referencial']['visao'] ?: 'Não informada.');

        $xml .= $this->heading3("{$subRef['codigo']}.3 Valores Institucionais");
        $xml .= $this->renderBulletList($secoes['referencial']['valores'], 'Não informados.');

        $xml .= $this->heading3("{$subRef['codigo']}.4 Resultados Institucionais");
        $xml .= $this->renderBulletList($secoes['referencial']['resultados_institucionais'], 'Não informados.');

        return $xml;
    }

    private function renderEditorialSection(array $sub, array $secao, string $defaultNote, bool $primeira = false): string
    {
        $xml = $this->heading2("{$sub['codigo']} {$sub['titulo']}", $primeira);
        if (($secao['origem'] ?? '') === 'default') {
            $xml .= $this->noteParagraph($defaultNote);
        }

        $blocos = $secao['blocos'] ?? null;
        if (is_array($blocos) && !empty($blocos)) {
            foreach ($blocos as $bloco) {
                if (($bloco['tipo'] ?? '') === 'lista') {
                    $xml .= $this->renderBulletList($bloco['itens'] ?? [], '');
                } else {
                    $texto = trim((string) ($bloco['texto'] ?? ''));
                    if ($texto !== '') {
                        $xml .= $this->bodyParagraph($texto);
                    }
                }
            }
        } else {
            foreach ($secao['paragrafos'] ?? [] as $p) {
                $xml .= $this->bodyParagraph($p);
            }
        }

        return $xml;
    }

    private function buildCapituloDiagnostico(array $subs, array $secoes, string $fonteRodape, int &$quadroNum, int $larguraUtil): string
    {
        $xml = '';
        $primeiro = true;

        if (isset($subs['swot'])) {
            $sub = $subs['swot'];
            $xml .= $this->heading2("{$sub['codigo']} {$sub['titulo']}", $primeiro);
            $primeiro = false;
            if ($secoes['analises']['possui_swot']) {
                $quadroNum++;
                $xml .= $this->bodyParagraph('A matriz SWOT / FOFA sintetiza os fatores internos (forças e fraquezas) e externos (oportunidades e ameaças) considerados na formulação estratégica deste ciclo.');
                $xml .= $this->captionParagraph("Quadro {$quadroNum} – Matriz de Análise Ambiental (SWOT / FOFA)");
                $swot = $secoes['analises']['swot'];
                $wMeio = (int) floor($larguraUtil / 2);
                $xml .= $this->dataTable(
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
                    [$wMeio, $larguraUtil - $wMeio],
                    true
                );
                $xml .= $this->sourceParagraph($fonteRodape);
            } else {
                $xml .= $this->bodyParagraph('Matriz SWOT / FOFA não registrada para este planejamento.');
            }
        }

        if (isset($subs['pestal'])) {
            $sub = $subs['pestal'];
            $xml .= $this->heading2("{$sub['codigo']} {$sub['titulo']}", $primeiro);
            if ($secoes['analises']['possui_pestal']) {
                $quadroNum++;
                $xml .= $this->bodyParagraph('O diagnóstico macroambiental (PESTAL) avalia variáveis políticas, econômicas, sociais, tecnológicas, ambientais e legais com potencial de influência sobre os objetivos institucionais.');
                $xml .= $this->captionParagraph("Quadro {$quadroNum} – Diagnóstico Macroambiental (PESTAL)");
                $pestalRows = [];
                foreach ($secoes['analises']['pestal'] as $dim) {
                    $texto = !empty($dim['itens']) ? '• ' . implode("\n• ", $dim['itens']) : 'Não informado.';
                    $pestalRows[] = [$dim['titulo'], $texto];
                }
                $xml .= $this->dataTable(['Dimensão', 'Análise Contextual'], $pestalRows, $this->scaleWidths([2200, self::LARGURA_UTIL_DXA - 2200], $larguraUtil), true);
                $xml .= $this->sourceParagraph($fonteRodape);
            } else {
                $xml .= $this->bodyParagraph('Diagnóstico PESTAL não registrado para este planejamento.');
            }
        }

        return $xml;
    }

    private function buildCapituloArquitetura(array $subs, array $secoes, array $totais, string $fonteRodape, int &$tabelaNum, int $larguraUtil): string
    {
        $subMapa = $subs['mapa'];
        $xml = $this->heading2("{$subMapa['codigo']} {$subMapa['titulo']}", true);
        $xml .= $this->bodyParagraph("A arquitetura estratégica organiza-se em {$totais['eixos']} eixos temáticos, compreendendo {$totais['objetivos']} objetivos estratégicos e {$totais['krs']} resultados-chave (KRs), articulados de forma integrada às entregas das unidades.");

        if (empty($secoes['mapa_estrategico'])) {
            $xml .= $this->bodyParagraph('Nenhum eixo ou objetivo cadastrado neste planejamento.');
        } else {
            foreach ($secoes['mapa_estrategico'] as $idx => $eixo) {
                $xml .= $this->heading3("{$subMapa['codigo']}." . ($idx + 1) . " {$eixo['nome']}");
                $xml .= $this->noteParagraph("Composição: {$eixo['qtd_objetivos']} objetivos estratégicos, {$eixo['qtd_krs']} resultados-chave (KRs) e {$eixo['qtd_entregas']} entregas vinculadas.");
                $nomesObj = array_map(fn(array $o) => $o['nome'], $eixo['objetivos']);
                $xml .= $this->renderBulletList($nomesObj, 'Sem objetivos vinculados.');
            }
        }

        if (isset($subs['objetivos'])) {
            $subObj = $subs['objetivos'];
            $xml .= $this->heading2("{$subObj['codigo']} {$subObj['titulo']}");
            if (empty($secoes['plano_objetivos_metas'])) {
                $xml .= $this->bodyParagraph('Sem objetivos e metas registrados.');
            } else {
                foreach ($secoes['plano_objetivos_metas'] as $eixo) {
                    $tabelaNum++;
                    $xml .= $this->captionParagraph("Tabela {$tabelaNum} – Objetivos Estratégicos e Metas (KRs): {$eixo['nome']}");
                    $rows = [];
                    foreach ($eixo['objetivos'] as $obj) {
                        $textoObj = $obj['nome'];
                        if (!empty($obj['fundamentacao'])) {
                            $textoObj .= "\n{$obj['fundamentacao']}";
                        }
                        $rows[] = [$textoObj, (string) $obj['qtd_entregas'], (string) $obj['qtd_unidades']];
                        foreach ($obj['krs'] as $kr) {
                            $textoKr = "Meta (KR): {$kr['nome']}";
                            if (!empty($kr['fundamentacao'])) {
                                $textoKr .= "\n{$kr['fundamentacao']}";
                            }
                            $rows[] = [$textoKr, (string) $kr['qtd_entregas'], (string) $kr['qtd_unidades']];
                        }
                    }
                    $xml .= $this->dataTable(['Objetivo Estratégico / Meta (KR)', 'Entregas', 'Unidades'], $rows, $this->scaleWidths([6671, 1200, 1200], $larguraUtil), false, [1, 2]);
                    $xml .= $this->sourceParagraph($fonteRodape);
                }
            }
        }

        return $xml;
    }

    private function buildCapituloDesdobramento(
        array $subs,
        array $secoes,
        string $fonteRodape,
        int &$tabelaNum,
        int &$quadroNum,
        int $larguraUtil
    ): string {
        $xml = '';
        $primeiro = true;

        if (isset($subs['planos'])) {
            $sub = $subs['planos'];
            $resumo = $secoes['sintese_planos_acao']['resumo'];
            $xml .= $this->heading2("{$sub['codigo']} {$sub['titulo']}", $primeiro);
            $primeiro = false;
            $xml .= $this->bodyParagraph(
                "O desdobramento tático-operacional do ciclo contempla {$resumo['total_planos']} planos de ação setoriais distribuídos em {$resumo['total_unidades']} unidades administrativas e finalísticas, totalizando {$resumo['total_entregas']} entregas vinculadas às metas estratégicas institucionais."
            );

            $planos = $secoes['sintese_planos_acao']['planos'];
            if (!empty($planos)) {
                $tabelaNum++;
                $xml .= $this->captionParagraph("Tabela {$tabelaNum} – Síntese dos Planos de Ação Setoriais por Unidade");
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
                $xml .= $this->dataTable(
                    ['Unidade', 'Plano de Ação Setorial', 'Gestor Responsável', 'Vigência', 'Entregas'],
                    $rows,
                    $this->scaleWidths([1050, 3121, 2000, 1950, 950], $larguraUtil),
                    false,
                    [4]
                );
                $xml .= $this->sourceParagraph($fonteRodape);
            } else {
                $xml .= $this->bodyParagraph('Nenhum plano de ação setorial vinculado a este planejamento.');
            }
        }

        if (isset($subs['projetos'])) {
            $sub = $subs['projetos'];
            $projSec = $secoes['projetos_estruturantes'];
            $resProj = $projSec['resumo'];
            $xml .= $this->heading2("{$sub['codigo']} {$sub['titulo']}", $primeiro);
            $xml .= $this->bodyParagraph(
                "Estão vinculados ao planejamento {$resProj['total_projetos']} projetos estruturantes e grupos transversais estratégicos, reunindo {$resProj['total_marcos']} marcos e entregáveis programados para execução coordenada entre unidades."
            );

            if (!empty($projSec['projetos'])) {
                $quadroNum++;
                $xml .= $this->captionParagraph("Quadro {$quadroNum} – Portfólio de Projetos Estruturantes e Grupos Transversais");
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
                $xml .= $this->dataTable(
                    ['Código', 'Projeto / Objetivo', 'Líder e Participantes', 'KRs e Horizonte'],
                    $rows,
                    $this->scaleWidths([900, 4071, 2150, 1950], $larguraUtil),
                    true
                );
                $xml .= $this->sourceParagraph($fonteRodape);
            } else {
                $xml .= $this->bodyParagraph('Nenhum projeto estruturante vinculado a este planejamento.');
            }
        }

        return $xml;
    }

    private function buildCapituloRiscos(
        array $subs,
        array $secoes,
        string $fonteRodape,
        int &$tabelaNum,
        int &$quadroNum,
        int $larguraUtil
    ): string {
        $subPan = $subs['riscos_panorama'];
        $subMat = $subs['riscos_matriz'];
        $riscosSec = $secoes['riscos_estrategicos'];
        $resRisco = $riscosSec['resumo'];
        $mitStr = $resRisco['mitigacao_media_pct'] !== null
            ? number_format((float) $resRisco['mitigacao_media_pct'], 1, ',', '.') . '%'
            : 'Sem ações vinculadas';

        $xml = $this->heading2("{$subPan['codigo']} {$subPan['titulo']}", true);
        $xml .= $this->bodyParagraph(
            "A matriz institucional de riscos acompanha {$resRisco['total_riscos']} riscos estratégicos ativos vinculados ao ciclo, dos quais {$resRisco['criticos_altos']} apresentam severidade crítica ou alta e {$resRisco['atuacao_maxima']} demandam atuação máxima de governança."
        );

        $tabelaNum++;
        $xml .= $this->captionParagraph("Tabela {$tabelaNum} – Indicadores Consolidados da Gestão de Riscos Estratégicos");
        $xml .= $this->dataTable(
            ['Indicador', 'Valor Apurado'],
            [
                ['Riscos estratégicos ativos monitorados', (string) $resRisco['total_riscos']],
                ['Riscos classificados em nível crítico ou alto', (string) $resRisco['criticos_altos']],
                ['Riscos em atuação máxima de governança', (string) $resRisco['atuacao_maxima']],
                ['Mitigação média real apurada', $mitStr],
                ['Contingências em alerta ou acionadas', (string) $resRisco['contingencias_alerta']],
            ],
            $this->scaleWidths([6371, 2700], $larguraUtil),
            false,
            [1]
        );
        $xml .= $this->sourceParagraph($fonteRodape);

        $xml .= $this->heading2("{$subMat['codigo']} {$subMat['titulo']}");
        if (!empty($riscosSec['riscos'])) {
            $quadroNum++;
            $xml .= $this->captionParagraph("Quadro {$quadroNum} – Matriz de Riscos Estratégicos, Classificação e Mitigação");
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
            $xml .= $this->dataTable(
                ['Código', 'Risco / KRs Expostos', 'Classificação', 'Responsáveis / Status', 'Mitigação'],
                $rows,
                $this->scaleWidths([800, 3671, 1850, 1500, 1250], $larguraUtil),
                true,
                [4]
            );
            $xml .= $this->sourceParagraph($fonteRodape);
        } else {
            $xml .= $this->bodyParagraph('Nenhum risco estratégico mapeado para este ciclo.');
        }

        return $xml;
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
            $xml .= $this->paragraph("• {$item}", [
                'leftIndent' => 709,
                'align' => 'both',
                'spaceBefore' => 0,
                'spaceAfter' => 80,
                'size' => 24,
                'line' => 360,
            ]);
        }
        return $xml;
    }

    private function heading2(string $text, bool $primeiroNoCapitulo = false): string
    {
        return $this->paragraph($text, [
            'style' => 'Heading2',
            'spaceBefore' => $primeiroNoCapitulo ? 0 : 320,
            'spaceAfter' => 140,
            'line' => 300,
        ]);
    }

    private function heading3(string $text): string
    {
        return $this->paragraph($text, [
            'style' => 'Heading3',
            'spaceBefore' => 220,
            'spaceAfter' => 100,
            'line' => 300,
        ]);
    }

    private function bodyParagraph(string $text): string
    {
        return $this->paragraph($text, [
            'align' => 'both',
            'firstLine' => 709, // 1,25 cm ABNT
            'spaceBefore' => 0,
            'spaceAfter' => 120,
            'size' => 24, // 12 pt
            'line' => 360, // entrelinha 1,5
        ]);
    }

    private function noteParagraph(string $text): string
    {
        return $this->paragraph($text, [
            'italic' => true,
            'color' => '444444',
            'size' => 20,
            'spaceBefore' => 0,
            'spaceAfter' => 120,
            'line' => 276,
        ]);
    }

    private function captionParagraph(string $text): string
    {
        return $this->paragraph($text, [
            'bold' => true,
            'size' => 20,
            'align' => 'left',
            'keepNext' => true,
            'spaceBefore' => 200,
            'spaceAfter' => 80,
            'line' => 240,
        ]);
    }

    private function sourceParagraph(string $text): string
    {
        return $this->paragraph($text, [
            'size' => 20,
            'color' => '333333',
            'align' => 'left',
            'spaceBefore' => 60,
            'spaceAfter' => 220,
            'line' => 240,
        ]);
    }

    private function sectionBreakParagraph(string $sectPrXml): string
    {
        return '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="20" w:lineRule="exact"/><w:rPr><w:sz w:val="2"/></w:rPr>' . $sectPrXml . '</w:pPr></w:p>';
    }

    private function sectPrAbntSemNumero(array $layout, ?int $pgNumStart = null): string
    {
        $pgNumTag = $pgNumStart !== null ? "<w:pgNumType w:start=\"{$pgNumStart}\"/>" : '';
        return '<w:sectPr>'
            . '<w:type w:val="nextPage"/>'
            . '<w:headerReference w:type="default" r:id="rId5"/>'
            . '<w:pgSz w:w="' . $layout['pgW'] . '" w:h="' . $layout['pgH'] . '"' . $layout['orientAttr'] . '/>'
            . '<w:pgMar w:top="' . self::MARGEM_3CM_DXA . '" w:right="' . self::MARGEM_2CM_DXA . '" w:bottom="' . self::MARGEM_2CM_DXA . '" w:left="' . self::MARGEM_3CM_DXA . '" w:header="1134" w:footer="567" w:gutter="0"/>'
            . $pgNumTag
            . '</w:sectPr>';
    }

    private function sectPrDivisoria(array $layout): string
    {
        return '<w:sectPr>'
            . '<w:type w:val="nextPage"/>'
            . '<w:headerReference w:type="default" r:id="rId5"/>'
            . '<w:pgSz w:w="' . $layout['pgW'] . '" w:h="' . $layout['pgH'] . '"' . $layout['orientAttr'] . '/>'
            . '<w:pgMar w:top="0" w:right="0" w:bottom="0" w:left="0" w:header="0" w:footer="0" w:gutter="0"/>'
            . '</w:sectPr>';
    }

    private function sectPrAbntNumerado(array $layout): string
    {
        return '<w:sectPr>'
            . '<w:type w:val="nextPage"/>'
            . '<w:headerReference w:type="default" r:id="rId2"/>'
            . '<w:pgSz w:w="' . $layout['pgW'] . '" w:h="' . $layout['pgH'] . '"' . $layout['orientAttr'] . '/>'
            . '<w:pgMar w:top="' . self::MARGEM_3CM_DXA . '" w:right="' . self::MARGEM_2CM_DXA . '" w:bottom="' . self::MARGEM_2CM_DXA . '" w:left="' . self::MARGEM_3CM_DXA . '" w:header="1134" w:footer="567" w:gutter="0"/>'
            . '</w:sectPr>';
    }

    private function paragraph(string $text, array $opts = []): string
    {
        $pPr = '';
        if (!empty($opts['style'])) {
            $pPr .= '<w:pStyle w:val="' . $this->esc($opts['style']) . '"/>';
        }
        if (!empty($opts['keepNext'])) {
            $pPr .= '<w:keepNext/>';
        }
        if (isset($opts['spaceBefore']) || isset($opts['spaceAfter']) || isset($opts['line'])) {
            $before = (int) ($opts['spaceBefore'] ?? 0);
            $after = (int) ($opts['spaceAfter'] ?? 120);
            $line = (int) ($opts['line'] ?? 360);
            $pPr .= "<w:spacing w:before=\"{$before}\" w:after=\"{$after}\" w:line=\"{$line}\" w:lineRule=\"auto\"/>";
        }
        if (!empty($opts['leftIndent']) || !empty($opts['firstLine'])) {
            $left = (int) ($opts['leftIndent'] ?? 0);
            $firstLine = (int) ($opts['firstLine'] ?? 0);
            $attrs = ($left > 0 ? " w:left=\"{$left}\"" : '') . ($firstLine > 0 ? " w:firstLine=\"{$firstLine}\"" : '');
            $pPr .= "<w:ind{$attrs}/>";
        }
        if (!empty($opts['align'])) {
            $pPr .= '<w:jc w:val="' . $this->esc($opts['align']) . '"/>';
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
                . $this->tableCell((string) $row[0], $widths[0], true, 'EFEFEF')
                . $this->tableCell((string) $row[1], $widths[1], false, null)
                . '</w:tr>';
        }
        return $this->wrapTable($trs, $widths, true);
    }

    private function dataTable(array $headers, array $rows, array $widths, bool $quadroFechado = false, array $numericCols = []): string
    {
        $hdrBg = $quadroFechado ? 'EFEFEF' : null;
        $headerCells = '';
        foreach ($headers as $i => $h) {
            $align = in_array($i, $numericCols, true) ? 'right' : 'left';
            $headerCells .= $this->tableCell((string) $h, $widths[$i] ?? 2000, true, $hdrBg, $align);
        }
        $trs = "<w:tr><w:trPr><w:tblHeader/></w:trPr>{$headerCells}</w:tr>";

        foreach ($rows as $row) {
            $cells = '';
            foreach ($row as $i => $val) {
                $align = in_array($i, $numericCols, true) ? 'right' : 'left';
                $cells .= $this->tableCell((string) $val, $widths[$i] ?? 2000, false, null, $align);
            }
            $trs .= "<w:tr>{$cells}</w:tr>";
        }

        return $this->wrapTable($trs, $widths, $quadroFechado);
    }

    private function tableCell(string $text, int $width, bool $bold, ?string $shading, string $align = 'left'): string
    {
        $shd = $shading ? "<w:shd w:val=\"clear\" w:color=\"auto\" w:fill=\"{$shading}\"/>" : '';
        $p = $this->paragraph($text, [
            'bold' => $bold,
            'size' => 20, // 10 pt ABNT em tabelas/quadros
            'align' => $align,
            'spaceBefore' => 40,
            'spaceAfter' => 40,
            'line' => 240,
        ]);

        return "<w:tc><w:tcPr><w:tcW w:w=\"{$width}\" w:type=\"dxa\"/>{$shd}</w:tcPr>{$p}</w:tc>";
    }

    private function wrapTable(string $rowsXml, array $widths, bool $quadroFechado): string
    {
        $totalWidth = array_sum($widths);
        $grid = '';
        foreach ($widths as $w) {
            $grid .= "<w:gridCol w:w=\"{$w}\"/>";
        }

        if ($quadroFechado) {
            $borders = '<w:top w:val="single" w:sz="6" w:space="0" w:color="333333"/>'
                . '<w:left w:val="single" w:sz="6" w:space="0" w:color="333333"/>'
                . '<w:bottom w:val="single" w:sz="6" w:space="0" w:color="333333"/>'
                . '<w:right w:val="single" w:sz="6" w:space="0" w:color="333333"/>'
                . '<w:insideH w:val="single" w:sz="4" w:space="0" w:color="555555"/>'
                . '<w:insideV w:val="single" w:sz="4" w:space="0" w:color="555555"/>';
        } else {
            // Padrão estatístico IBGE/ABNT: laterais abertas
            $borders = '<w:top w:val="single" w:sz="10" w:space="0" w:color="111111"/>'
                . '<w:left w:val="none"/>'
                . '<w:bottom w:val="single" w:sz="10" w:space="0" w:color="111111"/>'
                . '<w:right w:val="none"/>'
                . '<w:insideH w:val="single" w:sz="4" w:space="0" w:color="CCCCCC"/>'
                . '<w:insideV w:val="none"/>';
        }

        return '<w:tbl><w:tblPr>'
            . "<w:tblW w:w=\"{$totalWidth}\" w:type=\"dxa\"/>"
            . "<w:tblBorders>{$borders}</w:tblBorders>"
            . '<w:tblCellMar><w:top w:w="70" w:type="dxa"/><w:left w:w="90" w:type="dxa"/><w:bottom w:w="70" w:type="dxa"/><w:right w:w="90" w:type="dxa"/></w:tblCellMar>'
            . "</w:tblPr><w:tblGrid>{$grid}</w:tblGrid>{$rowsXml}</w:tbl>";
    }

    private function buildHeaderAbntXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:hdr xmlns:w="' . self::NS_W . '">'
            . '<w:p><w:pPr><w:jc w:val="right"/></w:pPr>'
            . '<w:r><w:fldChar w:fldCharType="begin"/></w:r>'
            . '<w:r><w:instrText xml:space="preserve"> PAGE </w:instrText></w:r>'
            . '<w:r><w:fldChar w:fldCharType="separate"/></w:r>'
            . '<w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:color w:val="111111"/><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr><w:t>1</w:t></w:r>'
            . '<w:r><w:fldChar w:fldCharType="end"/></w:r>'
            . '</w:p></w:hdr>';
    }

    private function buildHeaderVazioXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:hdr xmlns:w="' . self::NS_W . '"><w:p/></w:hdr>';
    }

    private function buildSettingsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:settings xmlns:w="' . self::NS_W . '">'
            . '<w:updateFields w:val="true"/>'
            . '</w:settings>';
    }

    private function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:styles xmlns:w="' . self::NS_W . '">'
            . '<w:docDefaults><w:rPrDefault><w:rPr>'
            . '<w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial" w:eastAsia="Arial"/>'
            . '<w:color w:val="111111"/><w:sz w:val="24"/><w:szCs w:val="24"/>'
            . '</w:rPr></w:rPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
            . '<w:style w:type="paragraph" w:styleId="ChapterDividerTitle"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:pPr><w:outlineLvl w:val="0"/></w:pPr><w:rPr><w:b/><w:color w:val="FFFFFF"/><w:sz w:val="48"/><w:szCs w:val="48"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:outlineLvl w:val="1"/></w:pPr><w:rPr><w:b/><w:color w:val="111111"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading3"><w:name w:val="heading 3"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:outlineLvl w:val="2"/></w:pPr><w:rPr><w:b/><w:color w:val="222222"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:style>'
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
            . '<Override PartName="/word/settings.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.settings+xml"/>'
            . '<Override PartName="/word/header_abnt.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>'
            . '<Override PartName="/word/header_vazio.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>'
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
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header_abnt.xml"/>'
            . '<Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/settings" Target="settings.xml"/>'
            . '<Relationship Id="rId5" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header_vazio.xml"/>'
            . '</Relationships>';
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }
}
