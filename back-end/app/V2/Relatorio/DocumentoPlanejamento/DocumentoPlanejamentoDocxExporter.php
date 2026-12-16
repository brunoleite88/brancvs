<?php

declare(strict_types=1);

namespace App\V2\Relatorio\DocumentoPlanejamento;

use RuntimeException;
use ZipArchive;

/**
 * Gera arquivo DOCX (OOXML padrão Word) refletindo integralmente o layout Web ABNT do Documento Final:
 * - Capa, Folha de Rosto e Sumário com distribuição vertical fiel à versão Web (sem página em branco)
 * - Divisória colorida (#0F2B4C) em página única full-bleed com fio azul (#6C90B8) e roteiro com barra lateral
 * - Listas com recuo deslocado (hanging indent), quadros fechados e tabelas estatísticas IBGE/ABNT com formatação rica
 * - Numeração ABNT contínua iniciando na Folha de Rosto (oculta nos elementos pré-textuais e divisórias)
 */
class DocumentoPlanejamentoDocxExporter
{
    private const NS_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const NS_WP = 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing';
    private const NS_A = 'http://schemas.openxmlformats.org/drawingml/2006/main';
    private const NS_PIC = 'http://schemas.openxmlformats.org/drawingml/2006/picture';
    private const COR_DIVISORIA = '0F2B4C';
    private const COR_DIVISORIA_ACENTO = '6C90B8';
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

        $layout = $this->resolverLayout($doc['opcoes'] ?? []);
        $mapaImgPath = $doc['secoes']['mapa_estrategico_imagem']['path'] ?? null;
        $temMapaImg = is_string($mapaImgPath) && $mapaImgPath !== '' && is_file($mapaImgPath);

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml($temMapaImg));
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('word/_rels/document.xml.rels', $this->buildDocumentRelsXml($temMapaImg));
        $zip->addFromString('word/styles.xml', $this->buildStylesXml($layout));
        $zip->addFromString('word/settings.xml', $this->buildSettingsXml());
        $zip->addFromString('word/header_abnt.xml', $this->buildHeaderAbntXml());
        $zip->addFromString('word/header_vazio.xml', $this->buildHeaderVazioXml());
        if ($temMapaImg) {
            $zip->addFile($mapaImgPath, 'word/media/mapa_estrategico.png');
        }
        $zip->addFromString('word/document.xml', $this->buildDocumentXml($doc, $layout, $temMapaImg ? $mapaImgPath : null));

        $zip->close();

        return $docxPath;
    }

    private function buildDocumentXml(array $doc, array $layout, ?string $mapaImgPath = null): string
    {
        $plano = $doc['plano'];
        $secoes = $doc['secoes'];
        $opcoes = $doc['opcoes'];
        $totais = $doc['totais'];
        $capitulos = $doc['estrutura_capitulos'] ?? [];
        $orgaoUpper = mb_strtoupper((string) $plano['entidade_nome'], 'UTF-8');
        $orgaoComSigla = $orgaoUpper . (!empty($plano['entidade_sigla']) ? " ({$plano['entidade_sigla']})" : '');
        $localUpper = mb_strtoupper((string) ($plano['local_emissao'] ?? 'BRASIL'), 'UTF-8');
        $anoEmissao = (string) ($plano['ano_emissao'] ?? date('Y'));
        $fonteRodape = 'Fonte: ' . ($plano['entidade_sigla'] ?: $plano['entidade_nome']) . " / SIGMA ({$anoEmissao}).";

        $body = '';

        // 1. CAPA (página 0 oculta → Folha de Rosto continua naturalmente em 1 sem página em branco par/ímpar)
        $body .= $this->buildCapaSection($doc, $orgaoComSigla, $localUpper, $anoEmissao, $layout);

        // 2. FOLHA DE ROSTO / FICHA TÉCNICA (página ABNT 1, numeração oculta)
        $body .= $this->buildFolhaRostoSection($doc, $orgaoComSigla, $plano, $opcoes, $secoes, $totais, $localUpper, $anoEmissao, $layout);

        // 3. SUMÁRIO (NBR 6027 — pontilhado líder igual à Web + campo TOC automático no Word)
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
                $body .= $this->buildCapituloDiagnostico($subsByChave, $secoes, $opcoes, $fonteRodape, $quadroNum, $layout['larguraUtil']);
            } elseif ($cap['chave'] === 'arquitetura') {
                $body .= $this->buildCapituloArquitetura($subsByChave, $secoes, $totais, $plano, $fonteRodape, $tabelaNum, $layout['larguraUtil'], $mapaImgPath);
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
            . '<w:document xmlns:w="' . self::NS_W . '" xmlns:r="' . self::NS_R . '" xmlns:wp="' . self::NS_WP . '" xmlns:a="' . self::NS_A . '" xmlns:pic="' . self::NS_PIC . '">'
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
            'alturaUtil' => $pgH - self::MARGEM_3CM_DXA - self::MARGEM_2CM_DXA,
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
        $larg = $layout['larguraUtil'];

        $pTopo = $this->paragraph($orgaoComSigla, [
            'bold' => true,
            'size' => 24,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => 60,
            'line' => 276,
        ]);

        if (!empty($plano['unidade_nome'])) {
            $unidadeLabel = ($plano['unidade_sigla'] ? "{$plano['unidade_sigla']} – " : '') . $plano['unidade_nome'];
            $pTopo .= $this->paragraph($unidadeLabel, [
                'size' => 22,
                'align' => 'center',
                'spaceBefore' => 0,
                'spaceAfter' => 0,
                'line' => 276,
            ]);
        }

        $pCentro = $this->paragraph(mb_strtoupper((string) $doc['titulo_documento'], 'UTF-8'), [
            'bold' => true,
            'size' => 32,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => 180,
            'line' => 320,
        ]);
        $pCentro .= $this->paragraph((string) $plano['nome'], [
            'bold' => true,
            'size' => 26,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => 0,
            'line' => 300,
        ]);

        $pRodape = $this->paragraph($localUpper, [
            'size' => 24,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => 60,
            'line' => 276,
        ]);
        $pRodape .= $this->paragraph($anoEmissao, [
            'size' => 24,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => 0,
            'line' => 276,
        ]);

        // Distribuição vertical idêntica à Web (.abnt-capa: topo / centro / rodapé) dentro de alturaUtil - 470 dxa
        $h1 = $paisagem ? 1400 : 2200;
        $h2 = $paisagem ? 5900 : 9300;
        $h3 = $paisagem ? 1300 : 2000;

        $tabelaCapa = $this->borderlessLayoutTable($larg, [
            ['height' => $h1, 'rule' => 'exact', 'vAlign' => 'top', 'content' => $pTopo],
            ['height' => $h2, 'rule' => 'exact', 'vAlign' => 'center', 'content' => $pCentro],
            ['height' => $h3, 'rule' => 'exact', 'vAlign' => 'bottom', 'content' => $pRodape],
        ]);

        // Capa inicia contagem em 0 (oculta) para que a Folha de Rosto seja naturalmente página 1 sem página em branco
        return $tabelaCapa . $this->sectionBreakParagraph($this->sectPrAbntSemNumero($layout, 0, false));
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
        $larg = $layout['larguraUtil'];

        $pTopo = $this->paragraph($orgaoComSigla, [
            'bold' => true,
            'size' => 24,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => 0,
            'line' => 276,
        ]);

        $miolo = $this->paragraph(mb_strtoupper((string) $doc['titulo_documento'], 'UTF-8'), [
            'bold' => true,
            'size' => 28,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => 80,
            'line' => 290,
        ]);
        $miolo .= $this->paragraph((string) $plano['nome'], [
            'bold' => true,
            'size' => 24,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => $paisagem ? 220 : 480,
            'line' => 276,
        ]);

        $entSigla = !empty($plano['entidade_sigla']) ? " ({$plano['entidade_sigla']})" : '';
        $notaNatureza = "Documento oficial consolidador do Planejamento Estratégico Institucional da {$plano['entidade_nome']}{$entSigla}, reunindo contextualização histórica, referencial estratégico, diagnóstico situacional, arquitetura de objetivos e resultados-chave, desdobramento tático-operacional, projetos estruturantes e matriz de riscos para o ciclo {$plano['periodo_formatado']}.";
        $miolo .= $this->paragraph($notaNatureza, [
            'size' => 20,
            'color' => '222222',
            'leftIndent' => (int) round($larg * 0.36), // 36% idêntico à Web (.abnt-natureza)
            'align' => 'both',
            'spaceBefore' => 0,
            'spaceAfter' => $paisagem ? 220 : 480,
            'line' => 260,
        ]);

        $miolo .= $this->paragraph('FICHA TÉCNICA DO PLANEJAMENTO', [
            'bold' => true,
            'size' => 20,
            'align' => 'left',
            'spaceBefore' => 40,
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
            $fichaRows[] = ['Projetos Estruturantes', "{$totais['projetos_estruturantes']} projetos estruturantes e grupos transversais sugeridos"];
        }
        if (!empty($opcoes['incluir_riscos_estrategicos'])) {
            $riscosTot = $totais['riscos_estrategicos'] ?? 0;
            $critAltos = $secoes['riscos_estrategicos']['resumo']['criticos_altos'] ?? 0;
            $fichaRows[] = ['Gestão de Riscos', "{$riscosTot} riscos institucionais mapeados ({$critAltos} críticos/altos)"];
        }
        $fichaRows[] = ['Data e Hora de Emissão', $plano['gerado_em']];

        $wCol1 = (int) round($larg * 0.32); // 32% idêntico à Web
        $miolo .= $this->keyValueTable($fichaRows, [$wCol1, $larg - $wCol1], $paisagem);

        $pRodape = $this->paragraph($localUpper, [
            'size' => 24,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => 60,
            'line' => 276,
        ]);
        $pRodape .= $this->paragraph($anoEmissao, [
            'size' => 24,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => 0,
            'line' => 276,
        ]);

        $h1 = $paisagem ? 700 : 1400;
        $h2 = $paisagem ? 6800 : 10300;
        $h3 = $paisagem ? 1050 : 1800;

        $tabelaRosto = $this->borderlessLayoutTable($larg, [
            ['height' => $h1, 'rule' => 'atLeast', 'vAlign' => 'top', 'content' => $pTopo],
            ['height' => $h2, 'rule' => 'atLeast', 'vAlign' => 'center', 'content' => $miolo],
            ['height' => $h3, 'rule' => 'atLeast', 'vAlign' => 'bottom', 'content' => $pRodape],
        ]);

        return $tabelaRosto . $this->sectionBreakParagraph($this->sectPrAbntSemNumero($layout));
    }

    private function buildSumarioSection(array $capitulos, array $layout): string
    {
        $paisagem = $layout['paisagem'];
        $larg = $layout['larguraUtil'];

        $xml = $this->paragraph('SUMÁRIO', [
            'bold' => true,
            'size' => 24,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => $paisagem ? 240 : 400,
            'line' => 276,
        ]);

        $fallbackRows = '';
        foreach ($capitulos as $cap) {
            $capTit = "{$cap['codigo']} " . mb_strtoupper((string) $cap['titulo'], 'UTF-8');
            $rotulo = mb_strtoupper((string) ($cap['rotulo'] ?? ''), 'UTF-8');
            $fallbackRows .= $this->tocEntryParagraph($capTit, $rotulo, $larg, true, $paisagem ? 110 : 160);

            foreach ($cap['subsecoes'] as $sub) {
                $subTit = "{$sub['codigo']} {$sub['titulo']}";
                $fallbackRows .= $this->tocEntryParagraph($subTit, (string) $sub['codigo'], $larg, false, 30);
            }
        }

        // Campo nativo TOC do Word: mantém pontilhado líder igual à Web e atualiza paginação ao abrir no Word
        $xml .= '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="20" w:lineRule="exact"/></w:pPr>'
            . '<w:r><w:fldChar w:fldCharType="begin" w:dirty="true"/></w:r>'
            . '<w:r><w:instrText xml:space="preserve"> TOC \o "1-2" \h \z \u </w:instrText></w:r>'
            . '<w:r><w:fldChar w:fldCharType="separate"/></w:r></w:p>'
            . $fallbackRows
            . '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="20" w:lineRule="exact"/></w:pPr>'
            . '<w:r><w:fldChar w:fldCharType="end"/></w:r></w:p>';

        return $xml . $this->sectionBreakParagraph($this->sectPrAbntSemNumero($layout));
    }

    private function tocEntryParagraph(string $label, string $ref, int $larguraUtil, bool $isCapitulo, int $spaceBefore): string
    {
        $styleId = $isCapitulo ? 'TOC1' : 'TOC2';
        $indentXml = $isCapitulo ? '' : '<w:ind w:left="450"/>';
        $pPr = '<w:pPr>'
            . "<w:pStyle w:val=\"{$styleId}\"/>"
            . "<w:tabs><w:tab w:val=\"right\" w:leader=\"dot\" w:pos=\"{$larguraUtil}\"/></w:tabs>"
            . "<w:spacing w:before=\"{$spaceBefore}\" w:after=\"40\" w:line=\"280\" w:lineRule=\"auto\"/>"
            . $indentXml
            . '</w:pPr>';

        $rPrLabel = '<w:rPr>'
            . ($isCapitulo ? '<w:b/>' : '')
            . '<w:color w:val="111111"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr>';
        $rPrRef = '<w:rPr><w:color w:val="444444"/><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr>';

        return '<w:p>' . $pPr
            . '<w:r>' . $rPrLabel . '<w:t xml:space="preserve">' . $this->esc($label) . '</w:t></w:r>'
            . '<w:r>' . $rPrRef . '<w:tab/></w:r>'
            . '<w:r>' . $rPrRef . '<w:t xml:space="preserve">' . $this->esc($ref) . '</w:t></w:r>'
            . '</w:p>';
    }

    private function buildDivisoriaCapituloSection(array $doc, array $cap, string $orgaoComSigla, array $layout): string
    {
        $paisagem = $layout['paisagem'];
        $larg = $layout['pgW'];

        // Topo: Entidade (#B8CCE0) + CAPÍTULO XX (branco negrito) + fio horizontal (#6C90B8)
        $pEntidade = $this->paragraph($orgaoComSigla, [
            'color' => 'B8CCE0',
            'size' => 19,
            'letterSpacing' => 16,
            'align' => 'left',
            'spaceBefore' => 0,
            'spaceAfter' => $paisagem ? 180 : 280,
            'line' => 260,
        ]);

        $pRotulo = $this->paragraph(mb_strtoupper((string) $cap['rotulo'], 'UTF-8'), [
            'bold' => true,
            'color' => 'FFFFFF',
            'size' => 28,
            'letterSpacing' => 28,
            'align' => 'left',
            'spaceBefore' => 0,
            'spaceAfter' => 120,
            'line' => 280,
        ]);

        // Fio horizontal #6C90B8 (equivalente a .abnt-divisoria-fio width: 9rem; border-top: 2px solid #6c90b8)
        $fioXml = '<w:tbl><w:tblPr>'
            . '<w:tblW w:w="2400" w:type="dxa"/>'
            . '<w:tblBorders>'
            . '<w:top w:val="single" w:sz="16" w:space="0" w:color="' . self::COR_DIVISORIA_ACENTO . '"/>'
            . '<w:left w:val="none"/><w:bottom w:val="none"/><w:right w:val="none"/><w:insideH w:val="none"/><w:insideV w:val="none"/>'
            . '</w:tblBorders>'
            . '<w:tblLayout w:type="fixed"/>'
            . '<w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:left w:w="0" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tblCellMar>'
            . '</w:tblPr><w:tblGrid><w:gridCol w:w="2400"/></w:tblGrid>'
            . '<w:tr><w:trPr><w:trHeight w:val="40" w:hRule="exact"/></w:trPr>'
            . '<w:tc><w:tcPr><w:tcW w:w="2400" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="' . self::COR_DIVISORIA . '"/></w:tcPr>'
            . '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="20" w:lineRule="exact"/></w:pPr></w:p></w:tc></w:tr></w:tbl>';

        $topoContent = $pEntidade . $pRotulo . $fioXml;

        // Centro: Título do Capítulo (Heading 1 para TOC) + Roteiro com barra lateral #6C90B8
        $pTitulo = $this->paragraph("{$cap['codigo']} " . mb_strtoupper((string) $cap['titulo'], 'UTF-8'), [
            'style' => 'ChapterDividerTitle',
            'bold' => true,
            'color' => 'FFFFFF',
            'size' => $paisagem ? 44 : 48,
            'align' => 'left',
            'spaceBefore' => 0,
            'spaceAfter' => $paisagem ? 260 : 380,
            'line' => 280,
        ]);

        $roteiroBorder = '<w:pBdr><w:left w:val="single" w:sz="18" w:space="12" w:color="' . self::COR_DIVISORIA_ACENTO . '"/></w:pBdr>';
        $roteiroXml = $this->paragraph('SEÇÕES DO CAPÍTULO', [
            'color' => 'B8CCE0',
            'size' => 18,
            'letterSpacing' => 20,
            'leftIndent' => 240,
            'align' => 'left',
            'spaceBefore' => 0,
            'spaceAfter' => 80,
            'line' => 260,
            'pBdrXml' => $roteiroBorder,
        ]);
        foreach ($cap['subsecoes'] as $idxSub => $sub) {
            $isLastSub = ($idxSub === count($cap['subsecoes']) - 1);
            $roteiroXml .= $this->paragraph("{$sub['codigo']} {$sub['titulo']}", [
                'color' => 'EEF4FA',
                'size' => 24,
                'leftIndent' => 240,
                'align' => 'left',
                'spaceBefore' => 0,
                'spaceAfter' => $isLastSub ? 0 : 60,
                'line' => 320,
                'pBdrXml' => $roteiroBorder,
            ]);
        }

        // Rodapé da divisória
        $pRodape = $this->paragraph("{$doc['titulo_documento']} — {$doc['plano']['nome']}", [
            'color' => 'B8CCE0',
            'size' => 19,
            'align' => 'left',
            'spaceBefore' => 0,
            'spaceAfter' => 0,
            'line' => 260,
        ]);

        $shd = '<w:shd w:val="clear" w:color="auto" w:fill="' . self::COR_DIVISORIA . '"/>';

        // Alturas EXATAS com folga de segurança (>= 900 dxa abaixo de pgH) para NUNCA quebrar em 2 páginas
        $h1 = $paisagem ? 2150 : 3000;
        $h2 = $paisagem ? 7450 : 11000;
        $h3 = $paisagem ? 1400 : 1800;
        // Total: 11000 <= 11906 (folga 906 dxa) | 15800 <= 16838 (folga 1038 dxa)

        $pad1 = '<w:tcMar><w:top w:w="620" w:type="dxa"/><w:left w:w="1400" w:type="dxa"/><w:bottom w:w="80" w:type="dxa"/><w:right w:w="1400" w:type="dxa"/></w:tcMar>';
        $pad2 = '<w:tcMar><w:top w:w="140" w:type="dxa"/><w:left w:w="1400" w:type="dxa"/><w:bottom w:w="140" w:type="dxa"/><w:right w:w="1400" w:type="dxa"/></w:tcMar>';
        $pad3 = '<w:tcMar><w:top w:w="80" w:type="dxa"/><w:left w:w="1400" w:type="dxa"/><w:bottom w:w="480" w:type="dxa"/><w:right w:w="1400" w:type="dxa"/></w:tcMar>';

        $row1 = "<w:tr><w:trPr><w:cantSplit/><w:trHeight w:val=\"{$h1}\" w:hRule=\"exact\"/></w:trPr>"
            . "<w:tc><w:tcPr><w:tcW w:w=\"{$larg}\" w:type=\"dxa\"/>{$shd}{$pad1}<w:vAlign w:val=\"top\"/></w:tcPr>{$topoContent}</w:tc></w:tr>";
        $row2 = "<w:tr><w:trPr><w:cantSplit/><w:trHeight w:val=\"{$h2}\" w:hRule=\"exact\"/></w:trPr>"
            . "<w:tc><w:tcPr><w:tcW w:w=\"{$larg}\" w:type=\"dxa\"/>{$shd}{$pad2}<w:vAlign w:val=\"center\"/></w:tcPr>{$pTitulo}{$roteiroXml}</w:tc></w:tr>";
        $row3 = "<w:tr><w:trPr><w:cantSplit/><w:trHeight w:val=\"{$h3}\" w:hRule=\"exact\"/></w:trPr>"
            . "<w:tc><w:tcPr><w:tcW w:w=\"{$larg}\" w:type=\"dxa\"/>{$shd}{$pad3}<w:vAlign w:val=\"bottom\"/></w:tcPr>{$pRodape}</w:tc></w:tr>";

        $tabelaFull = '<w:tbl><w:tblPr>'
            . "<w:tblW w:w=\"{$larg}\" w:type=\"dxa\"/>"
            . '<w:tblCellSpacing w:w="0" w:type="dxa"/>'
            . '<w:tblBorders><w:top w:val="none"/><w:left w:val="none"/><w:bottom w:val="none"/><w:right w:val="none"/><w:insideH w:val="none"/><w:insideV w:val="none"/></w:tblBorders>'
            . '<w:tblLayout w:type="fixed"/>'
            . "</w:tblPr><w:tblGrid><w:gridCol w:w=\"{$larg}\"/></w:tblGrid>{$row1}{$row2}{$row3}</w:tbl>";

        return $tabelaFull . $this->sectionBreakParagraph($this->sectPrDivisoria($layout));
    }

    /**
     * Tabela estrutural invisível de 3 faixas verticais (topo / centro / rodapé) fiel ao flex layout da Web.
     *
     * @param array<int, array{height: int, rule: string, vAlign: string, content: string}> $rows
     */
    private function borderlessLayoutTable(int $width, array $rows): string
    {
        $trs = '';
        $pad = '<w:tcMar><w:top w:w="0" w:type="dxa"/><w:left w:w="0" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tcMar>';
        foreach ($rows as $row) {
            $h = (int) $row['height'];
            $rule = $row['rule'];
            $vAlign = $row['vAlign'];
            $trs .= "<w:tr><w:trPr><w:cantSplit/><w:trHeight w:val=\"{$h}\" w:hRule=\"{$rule}\"/></w:trPr>"
                . "<w:tc><w:tcPr><w:tcW w:w=\"{$width}\" w:type=\"dxa\"/>{$pad}<w:vAlign w:val=\"{$vAlign}\"/></w:tcPr>{$row['content']}</w:tc></w:tr>";
        }

        return '<w:tbl><w:tblPr>'
            . "<w:tblW w:w=\"{$width}\" w:type=\"dxa\"/>"
            . '<w:tblCellSpacing w:w="0" w:type="dxa"/>'
            . '<w:tblBorders><w:top w:val="none"/><w:left w:val="none"/><w:bottom w:val="none"/><w:right w:val="none"/><w:insideH w:val="none"/><w:insideV w:val="none"/></w:tblBorders>'
            . '<w:tblLayout w:type="fixed"/>'
            . "</w:tblPr><w:tblGrid><w:gridCol w:w=\"{$width}\"/></w:tblGrid>{$trs}</w:tbl>";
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
                $tipo = $bloco['tipo'] ?? '';
                if ($tipo === 'subtitulo') {
                    $texto = trim((string) ($bloco['texto'] ?? ''));
                    if ($texto !== '') {
                        $xml .= $this->heading3($texto);
                    }
                } elseif ($tipo === 'lista') {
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

    private function buildCapituloDiagnostico(
        array $subs,
        array $secoes,
        array $opcoes,
        string $fonteRodape,
        int &$quadroNum,
        int $larguraUtil
    ): string {
        $xml = '';
        $primeiro = true;

        if (isset($subs['workshop']) && is_array($secoes['diagnostico_workshop'] ?? null)) {
            $xml .= $this->renderEditorialSection($subs['workshop'], $secoes['diagnostico_workshop'], '', $primeiro);
            $primeiro = false;
        }

        if (isset($subs['alinhamento']) && is_array($secoes['diagnostico_alinhamento'] ?? null)) {
            $xml .= $this->renderEditorialSection($subs['alinhamento'], $secoes['diagnostico_alinhamento'], '', $primeiro);
            $primeiro = false;
        }

        if (isset($subs['diagnosticos_realizados'])) {
            $subDiag = $subs['diagnosticos_realizados'];
            $xml .= $this->heading2("{$subDiag['codigo']} {$subDiag['titulo']}", $primeiro);
            $primeiro = false;
            $xml .= $this->bodyParagraph('Tanto o primeiro workshop de apresentação da metodologia quanto as reuniões com chefias foram essenciais para a coleta de fatores ambientais internos e externos. Desses dados, pôde-se construir as análises a seguir:');

            $subIdx = 1;
            if (!empty($opcoes['incluir_swot'])) {
                $xml .= $this->heading3("{$subDiag['codigo']}.{$subIdx} Matriz SWOT / FOFA");
                $xml .= $this->renderBlocoSwot($secoes, $fonteRodape, $quadroNum, $larguraUtil);
                $subIdx++;
            }
            if (!empty($opcoes['incluir_pestal'])) {
                $xml .= $this->heading3("{$subDiag['codigo']}.{$subIdx} Diagnóstico Macroambiental (PESTAL)");
                $xml .= $this->renderBlocoPestal($secoes, $fonteRodape, $quadroNum, $larguraUtil);
            }
        } else {
            if (isset($subs['swot'])) {
                $sub = $subs['swot'];
                $xml .= $this->heading2("{$sub['codigo']} {$sub['titulo']}", $primeiro);
                $primeiro = false;
                $xml .= $this->renderBlocoSwot($secoes, $fonteRodape, $quadroNum, $larguraUtil);
            }

            if (isset($subs['pestal'])) {
                $sub = $subs['pestal'];
                $xml .= $this->heading2("{$sub['codigo']} {$sub['titulo']}", $primeiro);
                $xml .= $this->renderBlocoPestal($secoes, $fonteRodape, $quadroNum, $larguraUtil);
            }
        }

        return $xml;
    }

    private function renderBlocoSwot(array $secoes, string $fonteRodape, int &$quadroNum, int $larguraUtil): string
    {
        if (empty($secoes['analises']['possui_swot'])) {
            return $this->bodyParagraph('Matriz SWOT / FOFA não registrada para este planejamento.');
        }
        $quadroNum++;
        $xml = $this->bodyParagraph('A matriz SWOT / FOFA sintetiza os fatores internos (forças e fraquezas) e externos (oportunidades e ameaças), considerados no Workshop de apresentação de metodologia, nas reuniões técnicas e diálogos com chefias, a serem utilizados na formulação estratégica deste ciclo. O quadro a seguir organiza de forma objetiva os achados:');
        $xml .= $this->captionParagraph("Quadro {$quadroNum} – Matriz de Análise Ambiental (SWOT / FOFA)");
        $swot = $secoes['analises']['swot'];
        $wMeio = (int) floor($larguraUtil / 2);
        $xml .= $this->richDataTable(
            ['Ambiente Interno', 'Ambiente Externo'],
            [
                [
                    $this->buildAnalysisBlockCellXml($swot['forcas']),
                    $this->buildAnalysisBlockCellXml($swot['oportunidades']),
                ],
                [
                    $this->buildAnalysisBlockCellXml($swot['fraquezas']),
                    $this->buildAnalysisBlockCellXml($swot['ameacas']),
                ],
            ],
            [$wMeio, $larguraUtil - $wMeio],
            true,
            [],
            false
        );
        $xml .= $this->sourceParagraph($fonteRodape);
        return $xml;
    }

    private function renderBlocoPestal(array $secoes, string $fonteRodape, int &$quadroNum, int $larguraUtil): string
    {
        if (empty($secoes['analises']['possui_pestal'])) {
            return $this->bodyParagraph('Diagnóstico PESTAL não registrado para este planejamento.');
        }
        $quadroNum++;
        $xml = $this->bodyParagraph('Além da Matriz SWOT, outro diagnóstico importante a ser considerado antes da formulação de estratégias institucionais é o diagnóstico macroambiental (PESTAL), que avalia variáveis políticas, econômicas, sociais, tecnológicas, ambientais e legais com potencial de influência sobre os objetivos institucionais. Das discussões realizadas internamente, foram destacados alguns contextos, conforme o quadro a seguir:');
        $xml .= $this->captionParagraph("Quadro {$quadroNum} – Diagnóstico Macroambiental (PESTAL)");
        $pestalRows = [];
        foreach ($secoes['analises']['pestal'] as $dim) {
            $itensXml = !empty($dim['itens'])
                ? $this->buildCellBulletListXml($dim['itens'])
                : $this->cellParagraph('Não informado.');
            $pestalRows[] = [
                $this->cellParagraph((string) $dim['titulo'], ['bold' => true]),
                $itensXml,
            ];
        }
        $wDim = (int) round($larguraUtil * 0.24);
        $xml .= $this->richDataTable(
            ['Dimensão', 'Análise Contextual'],
            $pestalRows,
            [$wDim, $larguraUtil - $wDim],
            true
        );
        $xml .= $this->sourceParagraph($fonteRodape);
        return $xml;
    }

    private function buildCapituloArquitetura(
        array $subs,
        array $secoes,
        array $totais,
        array $plano,
        string $fonteRodape,
        int &$tabelaNum,
        int $larguraUtil,
        ?string $mapaImgPath = null
    ): string {
        $subMapa = $subs['mapa'];
        $siglaOrg = !empty($plano['entidade_sigla']) ? " pela {$plano['entidade_sigla']}" : '';
        $xml = $this->heading2("{$subMapa['codigo']} {$subMapa['titulo']}", true);
        $xml .= $this->bodyParagraph("A arquitetura estratégica desenhada{$siglaOrg} organiza-se em {$totais['eixos']} eixos temáticos, compreendendo {$totais['objetivos']} objetivos estratégicos e {$totais['krs']} resultados-chave (KRs), articulados de forma integrada às entregas das unidades.");

        if ($mapaImgPath !== null && is_file($mapaImgPath)) {
            $xml .= $this->imageParagraph($mapaImgPath, 'rId6', $larguraUtil, 'Mapa Estratégico Institucional');
        }

        if (empty($secoes['mapa_estrategico'])) {
            $xml .= $this->bodyParagraph('Nenhum eixo ou objetivo cadastrado neste planejamento.');
        } else {
            foreach ($secoes['mapa_estrategico'] as $idx => $eixo) {
                $xml .= $this->heading3("{$subMapa['codigo']}." . ($idx + 1) . " {$eixo['nome']}");
                $lblObj = ((int) $eixo['qtd_objetivos'] === 1) ? 'objetivo estratégico' : 'objetivos estratégicos';
                $lblKr = ((int) $eixo['qtd_krs'] === 1) ? 'resultado-chave (KR)' : 'resultados-chave (KRs)';
                $lblEnt = ((int) $eixo['qtd_entregas'] === 1) ? 'entrega vinculada' : 'entregas vinculadas';
                $xml .= $this->noteParagraph("Composição: {$eixo['qtd_objetivos']} {$lblObj}, {$eixo['qtd_krs']} {$lblKr} e {$eixo['qtd_entregas']} {$lblEnt}.");
                $nomesObj = array_map(fn(array $o) => $o['nome'], $eixo['objetivos']);
                $xml .= $this->renderBulletList($nomesObj, 'Sem objetivos vinculados.');
            }
        }

        if (isset($subs['objetivos'])) {
            $subObj = $subs['objetivos'];
            $xml .= $this->heading2("{$subObj['codigo']} {$subObj['titulo']}");
            $orgLabel = $plano['entidade_sigla'] ?: $plano['entidade_nome'];
            $xml .= $this->bodyParagraph("Os objetivos estratégicos definidos pela direção da {$orgLabel} para o ciclo de 2027-2030 foram segmentados em metas pactuadas com as unidades responsáveis pela execução ou apoio e foram discriminadas da seguinte forma:");
            if (empty($secoes['plano_objetivos_metas'])) {
                $xml .= $this->bodyParagraph('Sem objetivos e metas registrados.');
            } else {
                $wEnt = (int) round($larguraUtil * 0.14);
                $wUni = (int) round($larguraUtil * 0.14);
                $widths = [$larguraUtil - $wEnt - $wUni, $wEnt, $wUni];

                foreach ($secoes['plano_objetivos_metas'] as $eixo) {
                    $tabelaNum++;
                    $xml .= $this->captionParagraph("Tabela {$tabelaNum} – Objetivos Estratégicos e Metas (KRs): {$eixo['nome']}");
                    $rows = [];
                    foreach ($eixo['objetivos'] as $obj) {
                        $cellObj = $this->cellParagraph((string) $obj['nome'], ['bold' => true]);
                        if (!empty($obj['fundamentacao'])) {
                            $cellObj .= $this->cellDetailParagraph((string) $obj['fundamentacao']);
                        }
                        $rows[] = [
                            $cellObj,
                            $this->cellParagraph((string) $obj['qtd_entregas'], ['bold' => true, 'align' => 'center']),
                            $this->cellParagraph((string) $obj['qtd_unidades'], ['align' => 'center']),
                        ];
                        foreach ($obj['krs'] as $kr) {
                            $cellKr = $this->cellParagraph((string) $kr['nome'], ['leftIndent' => 240]);
                            if (!empty($kr['fundamentacao'])) {
                                $cellKr .= $this->cellDetailParagraph((string) $kr['fundamentacao'], 240);
                            }
                            $rows[] = [
                                $cellKr,
                                $this->cellParagraph((string) $kr['qtd_entregas'], ['align' => 'center']),
                                $this->cellParagraph((string) $kr['qtd_unidades'], ['align' => 'center']),
                            ];
                        }
                    }
                    $xml .= $this->richDataTable(['Objetivo Estratégico / Meta (KR)', 'Entregas', 'Unidades'], $rows, $widths, false, [1, 2]);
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
                "O desdobramento tático-operacional do ciclo contempla {$resumo['total_planos']} planos de ação setoriais distribuídos em {$resumo['total_unidades']} unidades administrativas e finalísticas, totalizando {$resumo['total_entregas']} entregas vinculadas às metas estratégicas institucionais. Esses planos de ação foram alinhados diretamente com os chefes das unidades em reuniões bilaterais e/ou por manifestações por escrito em processos administrativos e servem como cadernos de iniciativas orientadoras de ações e projetos aos gestores, com o propósito de auxiliar no atingimento das metas propostas pela instituição. Eles foram compilados conforme tabela a seguir:"
            );

            $planos = $secoes['sintese_planos_acao']['planos'];
            if (!empty($planos)) {
                $tabelaNum++;
                $xml .= $this->captionParagraph("Tabela {$tabelaNum} – Síntese dos Planos de Ação Setoriais por Unidade");
                $rows = [];
                foreach ($planos as $pl) {
                    $rows[] = [
                        $this->cellParagraph((string) $pl['unidade_sigla'], ['bold' => true, 'align' => 'center']),
                        $this->cellParagraph((string) $pl['nome']),
                        $this->cellParagraph((string) $pl['gestor'], ['align' => 'center']),
                        $this->cellParagraph("{$pl['data_inicio']} a {$pl['data_fim']}", ['align' => 'center']),
                        $this->cellParagraph((string) $pl['qtd_entregas'], ['align' => 'center']),
                    ];
                }
                $wUni = (int) round($larguraUtil * 0.12);
                $wGest = (int) round($larguraUtil * 0.24);
                $wVig = (int) round($larguraUtil * 0.18);
                $wEnt = (int) round($larguraUtil * 0.10);
                $xml .= $this->richDataTable(
                    ['Unidade', 'Plano de Ação Setorial', 'Gestor Responsável', 'Vigência', 'Entregas'],
                    $rows,
                    [$wUni, $larguraUtil - $wUni - $wGest - $wVig - $wEnt, $wGest, $wVig, $wEnt],
                    false,
                    [4]
                );
                $xml .= $this->sourceParagraph($fonteRodape);
            } else {
                $xml .= $this->bodyParagraph('Nenhum plano de ação setorial vinculado a este planejamento até o momento.');
            }
        }

        if (isset($subs['projetos'])) {
            $sub = $subs['projetos'];
            $projSec = $secoes['projetos_estruturantes'];
            $resProj = $projSec['resumo'];
            $xml .= $this->heading2("{$sub['codigo']} {$sub['titulo']}", $primeiro);
            $xml .= $this->bodyParagraph(
                "Estão vinculados ao planejamento {$resProj['total_projetos']} propostas de projetos estruturantes e grupos transversais estratégicos, que reúnem marcos e entregáveis programados para execução coordenada entre unidades."
            );

            if (!empty($projSec['projetos'])) {
                $quadroNum++;
                $xml .= $this->captionParagraph("Quadro {$quadroNum} – Portfólio de Projetos Estruturantes e Grupos Transversais");
                $rows = [];
                foreach ($projSec['projetos'] as $pr) {
                    $colDesc = $this->cellParagraph((string) $pr['titulo'], ['bold' => true]);
                    if (!empty($pr['tipo'])) {
                        $colDesc .= $this->cellDetailParagraph((string) $pr['tipo']);
                    }
                    if (!empty($pr['objetivo'])) {
                        $colDesc .= $this->cellDetailParagraph((string) $pr['objetivo']);
                    }

                    $colResp = $this->cellLabeledParagraph('Líder:', (string) $pr['lider'], false, 'center');
                    if (!empty($pr['unidades_participantes'])) {
                        $colResp .= $this->cellLabeledParagraph('Participantes:', (string) $pr['unidades_participantes'], true, 'center');
                    }

                    $colKrs = '';
                    if (!empty($pr['krs_vinculados'])) {
                        $colKrs .= $this->cellParagraph((string) $pr['krs_vinculados'], ['align' => 'center']);
                    }
                    if (!empty($pr['prazo'])) {
                        $colKrs .= $this->cellDetailParagraph((string) $pr['prazo'], 0, 'center');
                    }
                    if (!empty($pr['numero_processo_sei'])) {
                        $colKrs .= $this->cellDetailParagraph("SEI {$pr['numero_processo_sei']}", 0, 'center');
                    }
                    if ($colKrs === '') {
                        $colKrs = $this->cellParagraph('—', ['align' => 'center']);
                    }

                    $rows[] = [
                        $this->cellParagraph((string) $pr['codigo'], ['bold' => true, 'align' => 'center']),
                        $colDesc,
                        $colResp,
                        $colKrs,
                    ];
                }
                $wCod = (int) round($larguraUtil * 0.11);
                $wResp = (int) round($larguraUtil * 0.24);
                $wKrs = (int) round($larguraUtil * 0.22);
                $xml .= $this->richDataTable(
                    ['Código', 'Projeto / Objetivo', 'Líder e Unidades Envolvidas', 'KRs Vinculados / Horizonte'],
                    $rows,
                    [$wCod, $larguraUtil - $wCod - $wResp - $wKrs, $wResp, $wKrs],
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
        $wVal = (int) round($larguraUtil * 0.30);
        $coberturaStr = ($resRisco['riscos_com_acoes'] ?? 0) . ' / ' . $resRisco['total_riscos']
            . ' (' . ($resRisco['mitigacao_integral'] ?? 0) . ' integrais · ' . ($resRisco['mitigacao_parcial'] ?? 0) . ' parciais)';

        $xml .= $this->richDataTable(
            ['Indicador', 'Valor Apurado'],
            [
                [$this->cellParagraph('Riscos estratégicos ativos monitorados'), $this->cellParagraph((string) $resRisco['total_riscos'], ['align' => 'center'])],
                [$this->cellParagraph('Riscos classificados em nível crítico ou alto'), $this->cellParagraph((string) $resRisco['criticos_altos'], ['align' => 'center'])],
                [$this->cellParagraph('Riscos em atuação máxima de governança'), $this->cellParagraph((string) $resRisco['atuacao_maxima'], ['align' => 'center'])],
                [$this->cellParagraph('Riscos cobertos por ações mitigadoras vinculadas'), $this->cellParagraph($coberturaStr, ['align' => 'center'])],
                [$this->cellParagraph('Mitigação média real apurada (execução)'), $this->cellParagraph($mitStr, ['align' => 'center'])],
                [$this->cellParagraph('Contingências em alerta ou acionadas'), $this->cellParagraph((string) $resRisco['contingencias_alerta'], ['align' => 'center'])],
            ],
            [$larguraUtil - $wVal, $wVal],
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
                $colRisco = $this->cellParagraph((string) $rk['titulo'], ['bold' => true])
                    . $this->cellDetailParagraph((string) $rk['descricao_evento']);
                if (!empty($rk['krs_vinculados']) && $rk['krs_vinculados'] !== '—') {
                    $colRisco .= $this->cellLabeledParagraph('KRs/Objetivos:', (string) $rk['krs_vinculados'], true);
                }

                $colClass = $this->cellLabeledParagraph((string) $rk['nivel_inerente'], "(Res.: {$rk['nivel_residual']})", false, 'center')
                    . $this->cellDetailParagraph("Rel.: {$rk['relevancia']} · At.: {$rk['atuacao']}", 0, 'center');

                $colResp = $this->cellParagraph((string) $rk['responsaveis'], ['align' => 'center'])
                    . $this->cellDetailParagraph((string) $rk['status'], 0, 'center');

                $mitVal = $rk['indice_mitigacao_pct'] !== null
                    ? number_format((float) $rk['indice_mitigacao_pct'], 1, ',', '.') . '% exec.'
                    : '—';
                if (!empty($rk['grau_mitigacao'])) {
                    $colMit = $this->cellParagraph((string) $rk['grau_mitigacao'], ['bold' => true, 'align' => 'center'])
                        . $this->cellDetailParagraph("{$rk['qtd_acoes']} ação(ões) · {$mitVal}", 0, 'center');
                } else {
                    $colMit = $this->cellParagraph($mitVal, ['align' => 'center'])
                        . $this->cellDetailParagraph("{$rk['qtd_acoes']} ação(ões)", 0, 'center');
                }

                $rows[] = [
                    $this->cellParagraph((string) $rk['codigo'], ['bold' => true, 'align' => 'center']),
                    $colRisco,
                    $colClass,
                    $colResp,
                    $colMit,
                ];
            }
            $wCod = (int) round($larguraUtil * 0.09);
            $wClass = (int) round($larguraUtil * 0.19);
            $wResp = (int) round($larguraUtil * 0.15);
            $wMit = (int) round($larguraUtil * 0.16);
            $xml .= $this->richDataTable(
                ['Código', 'Risco / Evento e KRs Expostos', 'Classificação', 'Responsáveis / Status', 'Mitigação'],
                $rows,
                [$wCod, $larguraUtil - $wCod - $wClass - $wResp - $wMit, $wClass, $wResp, $wMit],
                true,
                [4]
            );
            $xml .= $this->sourceParagraph($fonteRodape);
        } else {
            $xml .= $this->bodyParagraph('Nenhum risco estratégico mapeado para este ciclo.');
        }

        return $xml;
    }

    private function buildAnalysisBlockCellXml(array $bloco): string
    {
        $xml = $this->cellParagraph((string) $bloco['titulo'], ['bold' => true, 'spaceAfter' => 60]);
        if (empty($bloco['itens'])) {
            return $xml . $this->cellParagraph('Não informado.');
        }

        return $xml . $this->buildCellBulletListXml($bloco['itens']);
    }

    private function buildCellBulletListXml(array $items): string
    {
        $xml = '';
        foreach ($items as $item) {
            $xml .= $this->bulletParagraph((string) $item, 19, 240, 260, 180, 30);
        }

        return $xml;
    }

    private function renderBulletList(array $items, string $emptyText): string
    {
        if (empty($items)) {
            return $emptyText !== '' ? $this->bodyParagraph($emptyText) : '';
        }
        $xml = '';
        foreach ($items as $item) {
            $xml .= $this->bulletParagraph((string) $item, 24, 360, 1080, 280, 80);
        }

        return $xml;
    }

    private function bulletParagraph(
        string $item,
        int $size,
        int $line,
        int $leftIndent,
        int $hanging,
        int $spaceAfter
    ): string {
        $pPr = '<w:pPr>'
            . "<w:tabs><w:tab w:val=\"left\" w:pos=\"{$leftIndent}\"/></w:tabs>"
            . "<w:spacing w:before=\"0\" w:after=\"{$spaceAfter}\" w:line=\"{$line}\" w:lineRule=\"auto\"/>"
            . "<w:ind w:left=\"{$leftIndent}\" w:hanging=\"{$hanging}\"/>"
            . '<w:jc w:val="both"/>'
            . '</w:pPr>';
        $rPr = "<w:rPr><w:sz w:val=\"{$size}\"/><w:szCs w:val=\"{$size}\"/></w:rPr>";

        return '<w:p>' . $pPr
            . "<w:r>{$rPr}<w:t xml:space=\"preserve\">•</w:t><w:tab/></w:r>"
            . $this->buildMultilineRuns($item, "<w:sz w:val=\"{$size}\"/><w:szCs w:val=\"{$size}\"/>")
            . '</w:p>';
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

    private function cellParagraph(string $text, array $opts = []): string
    {
        return $this->paragraph($text, array_merge([
            'size' => 20, // 10 pt ABNT
            'align' => 'left',
            'spaceBefore' => 20,
            'spaceAfter' => 30,
            'line' => 240,
        ], $opts));
    }

    private function cellDetailParagraph(string $text, int $leftIndent = 0, string $align = 'left'): string
    {
        return $this->paragraph($text, [
            'size' => 18, // ~9pt (.abnt-detalhe)
            'color' => '333333',
            'align' => $align,
            'leftIndent' => $leftIndent,
            'spaceBefore' => 10,
            'spaceAfter' => 25,
            'line' => 230,
        ]);
    }

    private function cellLabeledParagraph(string $label, string $value, bool $detail = false, string $align = 'left'): string
    {
        $sz = $detail ? 18 : 20;
        $color = $detail ? '333333' : '111111';
        $pPr = '<w:pPr><w:spacing w:before="15" w:after="25" w:line="235" w:lineRule="auto"/><w:jc w:val="' . $this->esc($align) . '"/></w:pPr>';
        $rBold = "<w:rPr><w:b/><w:color w:val=\"{$color}\"/><w:sz w:val=\"{$sz}\"/><w:szCs w:val=\"{$sz}\"/></w:rPr>";
        $rReg = "<w:rPr><w:color w:val=\"{$color}\"/><w:sz w:val=\"{$sz}\"/><w:szCs w:val=\"{$sz}\"/></w:rPr>";

        return '<w:p>' . $pPr
            . "<w:r>{$rBold}<w:t xml:space=\"preserve\">" . $this->esc($label . ' ') . '</w:t></w:r>'
            . "<w:r>{$rReg}<w:t xml:space=\"preserve\">" . $this->esc($value) . '</w:t></w:r>'
            . '</w:p>';
    }

    private function sectionBreakParagraph(string $sectPrXml): string
    {
        return '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="20" w:lineRule="exact"/><w:rPr><w:sz w:val="2"/></w:rPr>' . $sectPrXml . '</w:pPr></w:p>';
    }

    private function sectPrAbntSemNumero(array $layout, ?int $pgNumStart = null, bool $nextPage = true): string
    {
        $typeTag = $nextPage ? '<w:type w:val="nextPage"/>' : '';
        $pgNumTag = $pgNumStart !== null ? "<w:pgNumType w:start=\"{$pgNumStart}\"/>" : '';

        return '<w:sectPr>'
            . $typeTag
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
        if (!empty($opts['pBdrXml'])) {
            $pPr .= $opts['pBdrXml'];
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
        if (!empty($opts['letterSpacing'])) {
            $ls = (int) $opts['letterSpacing'];
            $rPr .= "<w:spacing w:val=\"{$ls}\"/>";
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

    private function keyValueTable(array $rows, array $widths, bool $compact = false): string
    {
        $sz = $compact ? 19 : 20;
        $trs = '';
        foreach ($rows as $row) {
            $pKey = $this->paragraph((string) $row[0], [
                'bold' => true,
                'size' => $sz,
                'align' => 'left',
                'spaceBefore' => 20,
                'spaceAfter' => 20,
                'line' => 230,
            ]);
            $pVal = $this->paragraph((string) $row[1], [
                'size' => $sz,
                'align' => 'left',
                'spaceBefore' => 20,
                'spaceAfter' => 20,
                'line' => 230,
            ]);
            $trs .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>'
                . $this->richTableCell($pKey, $widths[0], 'EFEFEF')
                . $this->richTableCell($pVal, $widths[1], null)
                . '</w:tr>';
        }

        return $this->wrapTable($trs, $widths, true, $compact);
    }

    /**
     * @param string[] $headers
     * @param array<int, string[]> $richRows Cada célula já contém XML de parágrafos (`<w:p>...</w:p>`)
     * @param int[] $widths
     * @param int[] $numericCols
     */
    private function richDataTable(
        array $headers,
        array $richRows,
        array $widths,
        bool $quadroFechado = false,
        array $numericCols = [],
        bool $cantSplitRows = true
    ): string {
        $hdrBg = $quadroFechado ? 'EFEFEF' : 'FFFFFF';
        $hdrBottomBorder = !$quadroFechado; // IBGE/ABNT: linha horizontal escura sob o cabeçalho
        $headerCells = '';
        foreach ($headers as $i => $h) {
            $pHdr = $this->cellParagraph((string) $h, ['bold' => true, 'align' => 'center']);
            $headerCells .= $this->richTableCell($pHdr, $widths[$i] ?? 2000, $hdrBg, $hdrBottomBorder);
        }
        $trs = "<w:tr><w:trPr><w:cantSplit/><w:tblHeader/></w:trPr>{$headerCells}</w:tr>";

        $rowPr = $cantSplitRows ? '<w:trPr><w:cantSplit/></w:trPr>' : '';
        foreach ($richRows as $row) {
            $cells = '';
            foreach ($row as $i => $cellContentXml) {
                $cells .= $this->richTableCell($cellContentXml, $widths[$i] ?? 2000, null);
            }
            $trs .= "<w:tr>{$rowPr}{$cells}</w:tr>";
        }

        return $this->wrapTable($trs, $widths, $quadroFechado);
    }

    private function richTableCell(string $contentXml, int $width, ?string $shading, bool $darkBottomBorder = false, string $vAlign = 'center'): string
    {
        $shd = $shading ? "<w:shd w:val=\"clear\" w:color=\"auto\" w:fill=\"{$shading}\"/>" : '';
        $tcBorders = $darkBottomBorder
            ? '<w:tcBorders><w:bottom w:val="single" w:sz="10" w:space="0" w:color="111111"/></w:tcBorders>'
            : '';

        return "<w:tc><w:tcPr><w:tcW w:w=\"{$width}\" w:type=\"dxa\"/>{$tcBorders}{$shd}<w:vAlign w:val=\"{$vAlign}\"/></w:tcPr>{$contentXml}</w:tc>";
    }

    private function wrapTable(string $rowsXml, array $widths, bool $quadroFechado, bool $compact = false): string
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
            $borders = '<w:top w:val="single" w:sz="12" w:space="0" w:color="111111"/>'
                . '<w:left w:val="none"/>'
                . '<w:bottom w:val="single" w:sz="12" w:space="0" w:color="111111"/>'
                . '<w:right w:val="none"/>'
                . '<w:insideH w:val="single" w:sz="4" w:space="0" w:color="CCCCCC"/>'
                . '<w:insideV w:val="none"/>';
        }

        $padV = $compact ? 50 : 75;
        $padH = $compact ? 85 : 95;

        return '<w:tbl><w:tblPr>'
            . "<w:tblW w:w=\"{$totalWidth}\" w:type=\"dxa\"/>"
            . "<w:tblBorders>{$borders}</w:tblBorders>"
            . '<w:tblLayout w:type="fixed"/>'
            . "<w:tblCellMar><w:top w:w=\"{$padV}\" w:type=\"dxa\"/><w:left w:w=\"{$padH}\" w:type=\"dxa\"/><w:bottom w:w=\"{$padV}\" w:type=\"dxa\"/><w:right w:w=\"{$padH}\" w:type=\"dxa\"/></w:tblCellMar>"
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
            . '<w:hdr xmlns:w="' . self::NS_W . '">'
            . '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="20" w:lineRule="exact"/><w:rPr><w:sz w:val="2"/><w:szCs w:val="2"/></w:rPr></w:pPr></w:p>'
            . '</w:hdr>';
    }

    private function buildSettingsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:settings xmlns:w="' . self::NS_W . '">'
            . '<w:updateFields w:val="true"/>'
            . '</w:settings>';
    }

    private function buildStylesXml(array $layout): string
    {
        $larg = $layout['larguraUtil'];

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
            . '<w:style w:type="paragraph" w:styleId="TOC1"><w:name w:val="toc 1"/><w:basedOn w:val="Normal"/><w:pPr><w:tabs><w:tab w:val="right" w:leader="dot" w:pos="' . $larg . '"/></w:tabs><w:spacing w:before="110" w:after="40" w:line="280" w:lineRule="auto"/></w:pPr><w:rPr><w:b/><w:color w:val="111111"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="TOC2"><w:name w:val="toc 2"/><w:basedOn w:val="Normal"/><w:pPr><w:tabs><w:tab w:val="right" w:leader="dot" w:pos="' . $larg . '"/></w:tabs><w:spacing w:before="30" w:after="40" w:line="280" w:lineRule="auto"/><w:ind w:left="450"/></w:pPr><w:rPr><w:color w:val="111111"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:style>'
            . '</w:styles>';
    }

    private function imageParagraph(string $imgPath, string $relId, int $larguraUtilDxa, string $altText): string
    {
        $info = @getimagesize($imgPath);
        $origW = ($info && !empty($info[0])) ? (int) $info[0] : 3200;
        $origH = ($info && !empty($info[1])) ? (int) $info[1] : 2080;

        $maxW = (int) round($larguraUtilDxa * 635);
        $maxH = (int) round(7600 * 635);
        $ratio = $origH / max(1, $origW);
        $cx = $maxW;
        $cy = (int) round($cx * $ratio);
        if ($cy > $maxH) {
            $cy = $maxH;
            $cx = (int) round($cy / $ratio);
        }
        $altEsc = $this->esc($altText);

        return '<w:p><w:pPr><w:spacing w:before="140" w:after="180"/><w:jc w:val="center"/></w:pPr>'
            . '<w:r><w:drawing>'
            . '<wp:inline distT="0" distB="0" distL="0" distR="0">'
            . "<wp:extent cx=\"{$cx}\" cy=\"{$cy}\"/>"
            . '<wp:effectExtent l="0" t="0" r="0" b="0"/>'
            . "<wp:docPr id=\"101\" name=\"{$altEsc}\" descr=\"{$altEsc}\"/>"
            . '<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<pic:pic>'
            . '<pic:nvPicPr>'
            . "<pic:cNvPr id=\"102\" name=\"mapa_estrategico.png\" descr=\"{$altEsc}\"/>"
            . '<pic:cNvPicPr><a:picLocks noChangeAspect="1"/></pic:cNvPicPr>'
            . '</pic:nvPicPr>'
            . '<pic:blipFill>'
            . "<a:blip r:embed=\"{$relId}\"/>"
            . '<a:stretch><a:fillRect/></a:stretch>'
            . '</pic:blipFill>'
            . '<pic:spPr>'
            . "<a:xfrm><a:off x=\"0\" y=\"0\"/><a:ext cx=\"{$cx}\" cy=\"{$cy}\"/></a:xfrm>"
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>'
            . '</pic:spPr>'
            . '</pic:pic>'
            . '</a:graphicData></a:graphic>'
            . '</wp:inline>'
            . '</w:drawing></w:r></w:p>';
    }

    private function buildContentTypesXml(bool $temPng = false): string
    {
        $pngDefault = $temPng ? '<Default Extension="png" ContentType="image/png"/>' : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . $pngDefault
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

    private function buildDocumentRelsXml(bool $temMapaImg = false): string
    {
        $imgRel = $temMapaImg
            ? '<Relationship Id="rId6" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/mapa_estrategico.png"/>'
            : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header_abnt.xml"/>'
            . '<Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/settings" Target="settings.xml"/>'
            . '<Relationship Id="rId5" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header_vazio.xml"/>'
            . $imgRel
            . '</Relationships>';
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }
}
