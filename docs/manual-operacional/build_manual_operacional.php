<?php

declare(strict_types=1);

/**
 * Gerador Oficial do Manual do Usuário do SIGMA (PGE-MA)
 * Padrão ABNT idêntico ao Documento Final do Planejamento Estratégico:
 * - Capa, Folha de Rosto com Ficha Técnica, Sumário (TOC automático no Word + paginado 2 passagens no PDF)
 * - Divisória de Capítulo full-bleed #0F2B4C com fio #6C90B8 e roteiro com barra lateral
 * - Arial 12pt, margens 3cm/2cm, quadros fechados (#EFEFEF), figuras reais com legenda ABNT e fonte
 *
 * Uso:
 *   php docs/manual-usuario/build_manual.php
 */

$repoRoot = dirname(__DIR__, 2);
require $repoRoot . '/back-end/vendor/autoload.php';

use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Frame;
use Dompdf\Options;

$baseDir = __DIR__;
$estruturaPath = $baseDir . '/manual_operacional_estrutura.json';
if (!is_file($estruturaPath)) {
    fwrite(STDERR, "Arquivo manual_operacional_estrutura.json não encontrado.\n");
    exit(1);
}

$manual = json_decode((string) file_get_contents($estruturaPath), true);
if (!is_array($manual)) {
    fwrite(STDERR, "JSON inválido em manual_estrutura.json.\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// 1. GERAR DOCX (OOXML PURO — PARIDADE 100% COM DOCUMENTO FINAL)
// ---------------------------------------------------------------------------
class ManualUsuarioDocxBuilder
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
    private const LARGURA_UTIL_DXA = 9071;

    private array $imagens = []; // [rId => ['path' => ..., 'target' => ..., 'ext' => ...]]
    private int $nextImgId = 10;
    private int $docPrId = 100;

    public function build(array $manual, string $baseDir, string $outputPath): void
    {
        $this->imagens = [];
        $this->nextImgId = 10;
        $this->docPrId = 100;

        $docXml = $this->buildDocumentXml($manual, $baseDir);

        $zip = new ZipArchive();
        if ($zip->open($outputPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Falha ao criar DOCX: {$outputPath}");
        }

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('word/_rels/document.xml.rels', $this->buildDocumentRelsXml());
        $zip->addFromString('word/styles.xml', $this->buildStylesXml());
        $zip->addFromString('word/settings.xml', $this->buildSettingsXml());
        $zip->addFromString('word/header_abnt.xml', $this->buildHeaderAbntXml());
        $zip->addFromString('word/header_vazio.xml', $this->buildHeaderVazioXml());
        foreach ($this->imagens as $img) {
            $zip->addFile($img['path'], 'word/' . $img['target']);
        }
        $zip->addFromString('word/document.xml', $docXml);
        $zip->close();
    }

    private function registrarImagem(string $absPath): ?string
    {
        if (!is_file($absPath)) {
            return null;
        }
        $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION) ?: 'png');
        $idx = $this->nextImgId++;
        $rId = 'rId' . $idx;
        $target = "media/fig_{$idx}.{$ext}";
        $this->imagens[$rId] = ['path' => $absPath, 'target' => $target, 'ext' => $ext];
        return $rId;
    }

    private function buildDocumentXml(array $manual, string $baseDir): string
    {
        $meta = $manual['meta'];
        $capitulos = $manual['capitulos'] ?? [];
        $orgaoComSigla = mb_strtoupper($meta['orgao'], 'UTF-8') . " ({$meta['sigla']})";
        $localUpper = mb_strtoupper($meta['local'], 'UTF-8');
        $ano = (string) $meta['ano'];
        $fontePadrao = $meta['fonte_padrao'] ?? "Fonte: {$meta['sigla']} / SIGMA ({$ano}).";

        $body = '';
        $body .= $this->buildCapa($meta, $orgaoComSigla, $localUpper, $ano);
        $body .= $this->buildFolhaRosto($meta, $orgaoComSigla, $localUpper, $ano, count($capitulos));
        $body .= $this->buildSumario($capitulos);

        $figNum = 0;
        $quadroNum = 0;

        foreach ($capitulos as $idxCap => $cap) {
            $body .= $this->buildDivisoria($meta, $cap, $orgaoComSigla);

            foreach ($cap['secoes'] as $idxSec => $sec) {
                $primeira = ($idxSec === 0);
                $body .= $this->heading2("{$sec['codigo']} {$sec['titulo']}", $primeira);

                foreach ($sec['blocos'] ?? [] as $bloco) {
                    $tipo = $bloco['tipo'] ?? 'paragrafo';
                    if ($tipo === 'subtitulo') {
                        $body .= $this->heading3((string) $bloco['texto']);
                    } elseif ($tipo === 'paragrafo') {
                        $body .= $this->bodyParagraph((string) $bloco['texto']);
                    } elseif ($tipo === 'nota') {
                        $body .= $this->noteParagraph((string) $bloco['texto']);
                    } elseif ($tipo === 'lista') {
                        foreach ($bloco['itens'] ?? [] as $it) {
                            $body .= $this->bulletParagraph((string) $it, 24, 360, 1080, 280, 80);
                        }
                    } elseif ($tipo === 'passos') {
                        foreach ($bloco['itens'] ?? [] as $pi => $it) {
                            $body .= $this->paragraph(($pi + 1) . '. ' . (string) $it, ['size' => 24, 'align' => 'both', 'leftIndent' => 720, 'firstLine' => 0, 'spaceBefore' => 0, 'spaceAfter' => 60, 'line' => 300]);
                        }
                    } elseif ($tipo === 'figura') {
                        $figNum++;
                        $imgPath = $baseDir . '/' . ltrim((string) $bloco['arquivo'], '/');
                        $rId = $this->registrarImagem($imgPath);
                        if ($rId) {
                            $body .= $this->captionParagraph("Figura {$figNum} – {$bloco['legenda']}");
                            $body .= $this->imageParagraph($imgPath, $rId, (string) $bloco['legenda']);
                            $body .= $this->sourceParagraph($bloco['fonte'] ?? $fontePadrao);
                        }
                    } elseif ($tipo === 'quadro') {
                        $quadroNum++;
                        $body .= $this->captionParagraph("Quadro {$quadroNum} – {$bloco['titulo']}");
                        $cols = $bloco['colunas'] ?? ['Elemento', 'Descrição / Função'];
                        $pesos = $bloco['larguras_pct'] ?? [30, 70];
                        $widths = [];
                        $acum = 0;
                        foreach ($pesos as $i => $pct) {
                            if ($i === count($pesos) - 1) {
                                $widths[] = self::LARGURA_UTIL_DXA - $acum;
                            } else {
                                $w = (int) round(self::LARGURA_UTIL_DXA * ($pct / 100));
                                $widths[] = $w;
                                $acum += $w;
                            }
                        }
                        $rowsXml = [];
                        foreach ($bloco['linhas'] ?? [] as $linha) {
                            $cells = [];
                            foreach ($linha as $ci => $val) {
                                $cells[] = $this->cellParagraph((string) $val, $ci === 0 ? ['bold' => true] : []);
                            }
                            $rowsXml[] = $cells;
                        }
                        $body .= $this->richDataTable($cols, $rowsXml, $widths);
                        $body .= $this->sourceParagraph($bloco['fonte'] ?? $fontePadrao);
                    }
                }
            }

            if ($idxCap < count($capitulos) - 1) {
                $body .= $this->sectionBreakParagraph($this->sectPrNumerado());
            }
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="' . self::NS_W . '" xmlns:r="' . self::NS_R . '" xmlns:wp="' . self::NS_WP . '" xmlns:a="' . self::NS_A . '" xmlns:pic="' . self::NS_PIC . '">'
            . '<w:body>' . $body . $this->sectPrNumerado() . '</w:body></w:document>';
    }

    private function buildCapa(array $meta, string $orgaoComSigla, string $localUpper, string $ano): string
    {
        $pTopo = $this->paragraph($orgaoComSigla, ['bold' => true, 'size' => 24, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 60, 'line' => 276])
            . $this->paragraph($meta['unidade'], ['size' => 22, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 0, 'line' => 276]);
        $pCentro = $this->paragraph(mb_strtoupper($meta['titulo'], 'UTF-8'), ['bold' => true, 'size' => 32, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 180, 'line' => 320])
            . $this->paragraph($meta['subtitulo'], ['bold' => true, 'size' => 26, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 0, 'line' => 300]);
        $pRodape = $this->paragraph($localUpper, ['size' => 24, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 60, 'line' => 276])
            . $this->paragraph($ano, ['size' => 24, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 0, 'line' => 276]);

        $tbl = $this->borderlessLayoutTable(self::LARGURA_UTIL_DXA, [
            ['height' => 2200, 'rule' => 'exact', 'vAlign' => 'top', 'content' => $pTopo],
            ['height' => 9300, 'rule' => 'exact', 'vAlign' => 'center', 'content' => $pCentro],
            ['height' => 2000, 'rule' => 'exact', 'vAlign' => 'bottom', 'content' => $pRodape],
        ]);
        return $tbl . $this->sectionBreakParagraph($this->sectPrSemNumero(0, false));
    }

    private function buildFolhaRosto(array $meta, string $orgaoComSigla, string $localUpper, string $ano, int $totalCaps): string
    {
        $pTopo = $this->paragraph($orgaoComSigla, ['bold' => true, 'size' => 24, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 0, 'line' => 276]);
        $miolo = $this->paragraph(mb_strtoupper($meta['titulo'], 'UTF-8'), ['bold' => true, 'size' => 28, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 80, 'line' => 290])
            . $this->paragraph($meta['subtitulo'], ['bold' => true, 'size' => 24, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 480, 'line' => 276])
            . $this->paragraph($meta['nota_natureza'], ['size' => 20, 'color' => '222222', 'leftIndent' => (int) round(self::LARGURA_UTIL_DXA * 0.36), 'align' => 'both', 'spaceBefore' => 0, 'spaceAfter' => 480, 'line' => 260])
            . $this->paragraph('FICHA TÉCNICA DO MANUAL', ['bold' => true, 'size' => 20, 'align' => 'left', 'spaceBefore' => 40, 'spaceAfter' => 80, 'line' => 240]);

        $ficha = [
            ['Sistema', $meta['sistema']],
            ['Órgão', $orgaoComSigla],
            ['Unidade Coordenadora', $meta['unidade']],
            ['Versão do Sistema', $meta['versao_sistema']],
            ['Abrangência Documentada', $meta['abrangencia'] ?? "{$totalCaps} capítulo(s) publicado(s)"],
            ['Data de Atualização', date('d/m/Y H:i')],
        ];
        $w1 = (int) round(self::LARGURA_UTIL_DXA * 0.32);
        $miolo .= $this->keyValueTable($ficha, [$w1, self::LARGURA_UTIL_DXA - $w1]);

        $pRodape = $this->paragraph($localUpper, ['size' => 24, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 60, 'line' => 276])
            . $this->paragraph($ano, ['size' => 24, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 0, 'line' => 276]);

        $tbl = $this->borderlessLayoutTable(self::LARGURA_UTIL_DXA, [
            ['height' => 1400, 'rule' => 'atLeast', 'vAlign' => 'top', 'content' => $pTopo],
            ['height' => 10300, 'rule' => 'atLeast', 'vAlign' => 'center', 'content' => $miolo],
            ['height' => 1800, 'rule' => 'atLeast', 'vAlign' => 'bottom', 'content' => $pRodape],
        ]);
        return $tbl . $this->sectionBreakParagraph($this->sectPrSemNumero());
    }

    private function buildSumario(array $capitulos): string
    {
        $xml = $this->paragraph('SUMÁRIO', ['bold' => true, 'size' => 24, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 400, 'line' => 276]);
        $rows = '';
        foreach ($capitulos as $cap) {
            $rows .= $this->tocEntry("{$cap['codigo']} " . mb_strtoupper($cap['titulo'], 'UTF-8'), mb_strtoupper($cap['rotulo'], 'UTF-8'), true, 160);
            foreach ($cap['secoes'] as $sec) {
                $rows .= $this->tocEntry("{$sec['codigo']} {$sec['titulo']}", (string) $sec['codigo'], false, 30);
            }
        }
        $xml .= '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="20" w:lineRule="exact"/></w:pPr>'
            . '<w:r><w:fldChar w:fldCharType="begin" w:dirty="true"/></w:r>'
            . '<w:r><w:instrText xml:space="preserve"> TOC \o "1-2" \h \z \u </w:instrText></w:r>'
            . '<w:r><w:fldChar w:fldCharType="separate"/></w:r></w:p>'
            . $rows
            . '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="20" w:lineRule="exact"/></w:pPr><w:r><w:fldChar w:fldCharType="end"/></w:r></w:p>';
        return $xml . $this->sectionBreakParagraph($this->sectPrSemNumero());
    }

    private function tocEntry(string $label, string $ref, bool $isCap, int $before): string
    {
        $style = $isCap ? 'TOC1' : 'TOC2';
        $ind = $isCap ? '' : '<w:ind w:left="450"/>';
        $pPr = "<w:pPr><w:pStyle w:val=\"{$style}\"/><w:tabs><w:tab w:val=\"right\" w:leader=\"dot\" w:pos=\"" . self::LARGURA_UTIL_DXA . "\"/></w:tabs><w:spacing w:before=\"{$before}\" w:after=\"40\" w:line=\"280\" w:lineRule=\"auto\"/>{$ind}</w:pPr>";
        $rL = '<w:rPr>' . ($isCap ? '<w:b/>' : '') . '<w:color w:val="111111"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr>';
        $rR = '<w:rPr><w:color w:val="444444"/><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr>';
        return "<w:p>{$pPr}<w:r>{$rL}<w:t xml:space=\"preserve\">" . $this->esc($label) . "</w:t></w:r><w:r>{$rR}<w:tab/></w:r><w:r>{$rR}<w:t xml:space=\"preserve\">" . $this->esc($ref) . '</w:t></w:r></w:p>';
    }

    private function buildDivisoria(array $meta, array $cap, string $orgaoComSigla): string
    {
        $larg = self::A4_W_DXA;
        $pEnt = $this->paragraph($orgaoComSigla, ['color' => 'B8CCE0', 'size' => 19, 'letterSpacing' => 16, 'align' => 'left', 'spaceBefore' => 0, 'spaceAfter' => 280, 'line' => 260]);
        $pRot = $this->paragraph(mb_strtoupper($cap['rotulo'], 'UTF-8'), ['bold' => true, 'color' => 'FFFFFF', 'size' => 28, 'letterSpacing' => 28, 'align' => 'left', 'spaceBefore' => 0, 'spaceAfter' => 120, 'line' => 280]);
        $fio = '<w:tbl><w:tblPr><w:tblW w:w="2400" w:type="dxa"/><w:tblBorders><w:top w:val="single" w:sz="16" w:space="0" w:color="' . self::COR_DIVISORIA_ACENTO . '"/><w:left w:val="none"/><w:bottom w:val="none"/><w:right w:val="none"/><w:insideH w:val="none"/><w:insideV w:val="none"/></w:tblBorders><w:tblLayout w:type="fixed"/><w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:left w:w="0" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid><w:gridCol w:w="2400"/></w:tblGrid><w:tr><w:trPr><w:trHeight w:val="40" w:hRule="exact"/></w:trPr><w:tc><w:tcPr><w:tcW w:w="2400" w:type="dxa"/><w:shd w:val="clear" w:color="auto" w:fill="' . self::COR_DIVISORIA . '"/></w:tcPr><w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="20" w:lineRule="exact"/></w:pPr></w:p></w:tc></w:tr></w:tbl>';

        $pTit = $this->paragraph("{$cap['codigo']} " . mb_strtoupper($cap['titulo'], 'UTF-8'), ['style' => 'ChapterDividerTitle', 'bold' => true, 'color' => 'FFFFFF', 'size' => 48, 'align' => 'left', 'spaceBefore' => 0, 'spaceAfter' => 380, 'line' => 280]);
        $bdr = '<w:pBdr><w:left w:val="single" w:sz="18" w:space="12" w:color="' . self::COR_DIVISORIA_ACENTO . '"/></w:pBdr>';
        $rot = $this->paragraph('SEÇÕES DO CAPÍTULO', ['color' => 'B8CCE0', 'size' => 18, 'letterSpacing' => 20, 'leftIndent' => 240, 'align' => 'left', 'spaceBefore' => 0, 'spaceAfter' => 80, 'line' => 260, 'pBdrXml' => $bdr]);
        foreach ($cap['secoes'] as $i => $s) {
            $rot .= $this->paragraph("{$s['codigo']} {$s['titulo']}", ['color' => 'EEF4FA', 'size' => 24, 'leftIndent' => 240, 'align' => 'left', 'spaceBefore' => 0, 'spaceAfter' => ($i === count($cap['secoes']) - 1) ? 0 : 60, 'line' => 320, 'pBdrXml' => $bdr]);
        }
        $pRod = $this->paragraph("{$meta['titulo']} — {$meta['subtitulo']}", ['color' => 'B8CCE0', 'size' => 19, 'align' => 'left', 'spaceBefore' => 0, 'spaceAfter' => 0, 'line' => 260]);
        $shd = '<w:shd w:val="clear" w:color="auto" w:fill="' . self::COR_DIVISORIA . '"/>';
        $pad1 = '<w:tcMar><w:top w:w="620" w:type="dxa"/><w:left w:w="1400" w:type="dxa"/><w:bottom w:w="80" w:type="dxa"/><w:right w:w="1400" w:type="dxa"/></w:tcMar>';
        $pad2 = '<w:tcMar><w:top w:w="140" w:type="dxa"/><w:left w:w="1400" w:type="dxa"/><w:bottom w:w="140" w:type="dxa"/><w:right w:w="1400" w:type="dxa"/></w:tcMar>';
        $pad3 = '<w:tcMar><w:top w:w="80" w:type="dxa"/><w:left w:w="1400" w:type="dxa"/><w:bottom w:w="480" w:type="dxa"/><w:right w:w="1400" w:type="dxa"/></w:tcMar>';

        $r1 = "<w:tr><w:trPr><w:cantSplit/><w:trHeight w:val=\"3000\" w:hRule=\"exact\"/></w:trPr><w:tc><w:tcPr><w:tcW w:w=\"{$larg}\" w:type=\"dxa\"/>{$shd}{$pad1}<w:vAlign w:val=\"top\"/></w:tcPr>{$pEnt}{$pRot}{$fio}</w:tc></w:tr>";
        $r2 = "<w:tr><w:trPr><w:cantSplit/><w:trHeight w:val=\"11000\" w:hRule=\"exact\"/></w:trPr><w:tc><w:tcPr><w:tcW w:w=\"{$larg}\" w:type=\"dxa\"/>{$shd}{$pad2}<w:vAlign w:val=\"center\"/></w:tcPr>{$pTit}{$rot}</w:tc></w:tr>";
        $r3 = "<w:tr><w:trPr><w:cantSplit/><w:trHeight w:val=\"1800\" w:hRule=\"exact\"/></w:trPr><w:tc><w:tcPr><w:tcW w:w=\"{$larg}\" w:type=\"dxa\"/>{$shd}{$pad3}<w:vAlign w:val=\"bottom\"/></w:tcPr>{$pRod}</w:tc></w:tr>";

        $tbl = "<w:tbl><w:tblPr><w:tblW w:w=\"{$larg}\" w:type=\"dxa\"/><w:tblCellSpacing w:w=\"0\" w:type=\"dxa\"/><w:tblBorders><w:top w:val=\"none\"/><w:left w:val=\"none\"/><w:bottom w:val=\"none\"/><w:right w:val=\"none\"/><w:insideH w:val=\"none\"/><w:insideV w:val=\"none\"/></w:tblBorders><w:tblLayout w:type=\"fixed\"/></w:tblPr><w:tblGrid><w:gridCol w:w=\"{$larg}\"/></w:tblGrid>{$r1}{$r2}{$r3}</w:tbl>";
        return $tbl . $this->sectionBreakParagraph($this->sectPrDivisoria());
    }

    private function imageParagraph(string $imgPath, string $rId, string $alt): string
    {
        $info = @getimagesize($imgPath);
        $ow = ($info && !empty($info[0])) ? (int) $info[0] : 1440;
        $oh = ($info && !empty($info[1])) ? (int) $info[1] : 900;
        $maxW = (int) round(self::LARGURA_UTIL_DXA * 635);
        $maxH = (int) round(4350 * 635);
        $ratio = $oh / max(1, $ow);
        $cx = $maxW;
        $cy = (int) round($cx * $ratio);
        if ($cy > $maxH) {
            $cy = $maxH;
            $cx = (int) round($cy / $ratio);
        }
        $id1 = $this->docPrId++;
        $id2 = $this->docPrId++;
        $altEsc = $this->esc($alt);

        return '<w:p><w:pPr><w:keepNext/><w:spacing w:before="80" w:after="60"/><w:jc w:val="center"/></w:pPr>'
            . '<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0">'
            . "<wp:extent cx=\"{$cx}\" cy=\"{$cy}\"/><wp:effectExtent l=\"0\" t=\"0\" r=\"0\" b=\"0\"/>"
            . "<wp:docPr id=\"{$id1}\" name=\"{$altEsc}\" descr=\"{$altEsc}\"/>"
            . '<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic>'
            . "<pic:nvPicPr><pic:cNvPr id=\"{$id2}\" name=\"fig.png\" descr=\"{$altEsc}\"/><pic:cNvPicPr><a:picLocks noChangeAspect=\"1\"/></pic:cNvPicPr></pic:nvPicPr>"
            . "<pic:blipFill><a:blip r:embed=\"{$rId}\"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>"
            . "<pic:spPr><a:xfrm><a:off x=\"0\" y=\"0\"/><a:ext cx=\"{$cx}\" cy=\"{$cy}\"/></a:xfrm><a:prstGeom prst=\"rect\"><a:avLst/></a:prstGeom><a:ln w=\"9525\"><a:solidFill><a:srgbClr val=\"CBD5E1\"/></a:solidFill></a:ln></pic:spPr>"
            . '</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
    }

    private function borderlessLayoutTable(int $w, array $rows): string
    {
        $pad = '<w:tcMar><w:top w:w="0" w:type="dxa"/><w:left w:w="0" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:right w:w="0" w:type="dxa"/></w:tcMar>';
        $trs = '';
        foreach ($rows as $row) {
            $trs .= "<w:tr><w:trPr><w:cantSplit/><w:trHeight w:val=\"{$row['height']}\" w:hRule=\"{$row['rule']}\"/></w:trPr><w:tc><w:tcPr><w:tcW w:w=\"{$w}\" w:type=\"dxa\"/>{$pad}<w:vAlign w:val=\"{$row['vAlign']}\"/></w:tcPr>{$row['content']}</w:tc></w:tr>";
        }
        return "<w:tbl><w:tblPr><w:tblW w:w=\"{$w}\" w:type=\"dxa\"/><w:tblCellSpacing w:w=\"0\" w:type=\"dxa\"/><w:tblBorders><w:top w:val=\"none\"/><w:left w:val=\"none\"/><w:bottom w:val=\"none\"/><w:right w:val=\"none\"/><w:insideH w:val=\"none\"/><w:insideV w:val=\"none\"/></w:tblBorders><w:tblLayout w:type=\"fixed\"/></w:tblPr><w:tblGrid><w:gridCol w:w=\"{$w}\"/></w:tblGrid>{$trs}</w:tbl>";
    }

    private function keyValueTable(array $rows, array $widths): string
    {
        $trs = '';
        foreach ($rows as $r) {
            $pK = $this->paragraph($r[0], ['bold' => true, 'size' => 20, 'align' => 'left', 'spaceBefore' => 20, 'spaceAfter' => 20, 'line' => 230]);
            $pV = $this->paragraph($r[1], ['size' => 20, 'align' => 'left', 'spaceBefore' => 20, 'spaceAfter' => 20, 'line' => 230]);
            $trs .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>' . $this->cell($pK, $widths[0], 'EFEFEF') . $this->cell($pV, $widths[1], null) . '</w:tr>';
        }
        return $this->wrapQuadro($trs, $widths);
    }

    private function richDataTable(array $headers, array $rows, array $widths): string
    {
        $hdr = '';
        foreach ($headers as $i => $h) {
            $hdr .= $this->cell($this->cellParagraph($h, ['bold' => true, 'align' => 'center']), $widths[$i], 'EFEFEF');
        }
        $trs = "<w:tr><w:trPr><w:cantSplit/><w:tblHeader/></w:trPr>{$hdr}</w:tr>";
        foreach ($rows as $r) {
            $cs = '';
            foreach ($r as $i => $c) {
                $cs .= $this->cell($c, $widths[$i], null);
            }
            $trs .= "<w:tr><w:trPr><w:cantSplit/></w:trPr>{$cs}</w:tr>";
        }
        return $this->wrapQuadro($trs, $widths);
    }

    private function cell(string $content, int $w, ?string $bg): string
    {
        $shd = $bg ? "<w:shd w:val=\"clear\" w:color=\"auto\" w:fill=\"{$bg}\"/>" : '';
        return "<w:tc><w:tcPr><w:tcW w:w=\"{$w}\" w:type=\"dxa\"/>{$shd}<w:vAlign w:val=\"center\"/></w:tcPr>{$content}</w:tc>";
    }

    private function wrapQuadro(string $trs, array $widths): string
    {
        $tot = array_sum($widths);
        $grid = implode('', array_map(fn($w) => "<w:gridCol w:w=\"{$w}\"/>", $widths));
        $b = '<w:top w:val="single" w:sz="6" w:space="0" w:color="333333"/><w:left w:val="single" w:sz="6" w:space="0" w:color="333333"/><w:bottom w:val="single" w:sz="6" w:space="0" w:color="333333"/><w:right w:val="single" w:sz="6" w:space="0" w:color="333333"/><w:insideH w:val="single" w:sz="4" w:space="0" w:color="555555"/><w:insideV w:val="single" w:sz="4" w:space="0" w:color="555555"/>';
        return "<w:tbl><w:tblPr><w:tblW w:w=\"{$tot}\" w:type=\"dxa\"/><w:tblBorders>{$b}</w:tblBorders><w:tblLayout w:type=\"fixed\"/><w:tblCellMar><w:top w:w=\"70\" w:type=\"dxa\"/><w:left w:w=\"95\" w:type=\"dxa\"/><w:bottom w:w=\"70\" w:type=\"dxa\"/><w:right w:w=\"95\" w:type=\"dxa\"/></w:tblCellMar></w:tblPr><w:tblGrid>{$grid}</w:tblGrid>{$trs}</w:tbl>";
    }

    private function heading2(string $t, bool $first = false): string { return $this->paragraph($t, ['style' => 'Heading2', 'spaceBefore' => $first ? 0 : 320, 'spaceAfter' => 140, 'line' => 300]); }
    private function heading3(string $t): string { return $this->paragraph($t, ['style' => 'Heading3', 'spaceBefore' => 220, 'spaceAfter' => 100, 'line' => 300]); }
    private function bodyParagraph(string $t): string { return $this->paragraph($t, ['align' => 'both', 'firstLine' => 709, 'spaceBefore' => 0, 'spaceAfter' => 120, 'size' => 24, 'line' => 360]); }
    private function noteParagraph(string $t): string { return $this->paragraph($t, ['italic' => true, 'color' => '444444', 'size' => 20, 'spaceBefore' => 0, 'spaceAfter' => 120, 'line' => 276]); }
    private function captionParagraph(string $t): string { return $this->paragraph($t, ['bold' => true, 'size' => 20, 'align' => 'left', 'keepNext' => true, 'spaceBefore' => 200, 'spaceAfter' => 80, 'line' => 240]); }
    private function sourceParagraph(string $t): string { return $this->paragraph($t, ['size' => 20, 'color' => '333333', 'align' => 'left', 'spaceBefore' => 60, 'spaceAfter' => 220, 'line' => 240]); }
    private function cellParagraph(string $t, array $o = []): string { return $this->paragraph($t, array_merge(['size' => 20, 'align' => 'left', 'spaceBefore' => 20, 'spaceAfter' => 30, 'line' => 240], $o)); }

    private function bulletParagraph(string $item, int $sz, int $line, int $left, int $hang, int $after): string
    {
        $pPr = "<w:pPr><w:tabs><w:tab w:val=\"left\" w:pos=\"{$left}\"/></w:tabs><w:spacing w:before=\"0\" w:after=\"{$after}\" w:line=\"{$line}\" w:lineRule=\"auto\"/><w:ind w:left=\"{$left}\" w:hanging=\"{$hang}\"/><w:jc w:val=\"both\"/></w:pPr>";
        $rPr = "<w:rPr><w:sz w:val=\"{$sz}\"/><w:szCs w:val=\"{$sz}\"/></w:rPr>";
        return "<w:p>{$pPr}<w:r>{$rPr}<w:t xml:space=\"preserve\">•</w:t><w:tab/></w:r><w:r>{$rPr}<w:t xml:space=\"preserve\">" . $this->esc($item) . '</w:t></w:r></w:p>';
    }

    private function paragraph(string $text, array $opts = []): string
    {
        $pPr = '';
        if (!empty($opts['style'])) $pPr .= '<w:pStyle w:val="' . $this->esc($opts['style']) . '"/>';
        if (!empty($opts['keepNext'])) $pPr .= '<w:keepNext/>';
        if (!empty($opts['pBdrXml'])) $pPr .= $opts['pBdrXml'];
        if (isset($opts['spaceBefore']) || isset($opts['spaceAfter']) || isset($opts['line'])) {
            $pPr .= '<w:spacing w:before="' . (int)($opts['spaceBefore'] ?? 0) . '" w:after="' . (int)($opts['spaceAfter'] ?? 120) . '" w:line="' . (int)($opts['line'] ?? 360) . '" w:lineRule="auto"/>';
        }
        if (!empty($opts['leftIndent']) || !empty($opts['firstLine'])) {
            $attrs = (!empty($opts['leftIndent']) ? ' w:left="' . (int)$opts['leftIndent'] . '"' : '') . (!empty($opts['firstLine']) ? ' w:firstLine="' . (int)$opts['firstLine'] . '"' : '');
            $pPr .= "<w:ind{$attrs}/>";
        }
        if (!empty($opts['align'])) $pPr .= '<w:jc w:val="' . $this->esc($opts['align']) . '"/>';

        $rPr = '';
        if (!empty($opts['bold'])) $rPr .= '<w:b/>';
        if (!empty($opts['italic'])) $rPr .= '<w:i/>';
        if (!empty($opts['color'])) $rPr .= '<w:color w:val="' . $this->esc($opts['color']) . '"/>';
        if (!empty($opts['letterSpacing'])) $rPr .= '<w:spacing w:val="' . (int)$opts['letterSpacing'] . '"/>';
        if (!empty($opts['size'])) $rPr .= '<w:sz w:val="' . (int)$opts['size'] . '"/><w:szCs w:val="' . (int)$opts['size'] . '"/>';
        $rPrTag = $rPr !== '' ? "<w:rPr>{$rPr}</w:rPr>" : '';

        return '<w:p>' . ($pPr !== '' ? "<w:pPr>{$pPr}</w:pPr>" : '') . "<w:r>{$rPrTag}<w:t xml:space=\"preserve\">" . $this->esc($text) . '</w:t></w:r></w:p>';
    }

    private function sectionBreakParagraph(string $sectPr): string
    {
        return '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="20" w:lineRule="exact"/><w:rPr><w:sz w:val="2"/></w:rPr>' . $sectPr . '</w:pPr></w:p>';
    }

    private function sectPrSemNumero(?int $start = null, bool $nextPage = true): string
    {
        return '<w:sectPr>' . ($nextPage ? '<w:type w:val="nextPage"/>' : '') . '<w:headerReference w:type="default" r:id="rId5"/>'
            . '<w:pgSz w:w="' . self::A4_W_DXA . '" w:h="' . self::A4_H_DXA . '"/>'
            . '<w:pgMar w:top="' . self::MARGEM_3CM_DXA . '" w:right="' . self::MARGEM_2CM_DXA . '" w:bottom="' . self::MARGEM_2CM_DXA . '" w:left="' . self::MARGEM_3CM_DXA . '" w:header="1134" w:footer="567" w:gutter="0"/>'
            . ($start !== null ? "<w:pgNumType w:start=\"{$start}\"/>" : '') . '</w:sectPr>';
    }

    private function sectPrDivisoria(): string
    {
        return '<w:sectPr><w:type w:val="nextPage"/><w:headerReference w:type="default" r:id="rId5"/>'
            . '<w:pgSz w:w="' . self::A4_W_DXA . '" w:h="' . self::A4_H_DXA . '"/>'
            . '<w:pgMar w:top="0" w:right="0" w:bottom="0" w:left="0" w:header="0" w:footer="0" w:gutter="0"/></w:sectPr>';
    }

    private function sectPrNumerado(): string
    {
        return '<w:sectPr><w:type w:val="nextPage"/><w:headerReference w:type="default" r:id="rId2"/>'
            . '<w:pgSz w:w="' . self::A4_W_DXA . '" w:h="' . self::A4_H_DXA . '"/>'
            . '<w:pgMar w:top="' . self::MARGEM_3CM_DXA . '" w:right="' . self::MARGEM_2CM_DXA . '" w:bottom="' . self::MARGEM_2CM_DXA . '" w:left="' . self::MARGEM_3CM_DXA . '" w:header="1134" w:footer="567" w:gutter="0"/></w:sectPr>';
    }

    private function buildHeaderAbntXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr xmlns:w="' . self::NS_W . '"><w:p><w:pPr><w:jc w:val="right"/></w:pPr><w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText xml:space="preserve"> PAGE </w:instrText></w:r><w:r><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:color w:val="111111"/><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr><w:t>1</w:t></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r></w:p></w:hdr>';
    }

    private function buildHeaderVazioXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr xmlns:w="' . self::NS_W . '"><w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="20" w:lineRule="exact"/><w:rPr><w:sz w:val="2"/><w:szCs w:val="2"/></w:rPr></w:pPr></w:p></w:hdr>';
    }

    private function buildSettingsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:settings xmlns:w="' . self::NS_W . '"><w:updateFields w:val="true"/></w:settings>';
    }

    private function buildStylesXml(): string
    {
        $larg = self::LARGURA_UTIL_DXA;
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:styles xmlns:w="' . self::NS_W . '">'
            . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial" w:eastAsia="Arial"/><w:color w:val="111111"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:rPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
            . '<w:style w:type="paragraph" w:styleId="ChapterDividerTitle"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:pPr><w:outlineLvl w:val="0"/></w:pPr><w:rPr><w:b/><w:color w:val="FFFFFF"/><w:sz w:val="48"/><w:szCs w:val="48"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:outlineLvl w:val="1"/></w:pPr><w:rPr><w:b/><w:color w:val="111111"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading3"><w:name w:val="heading 3"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:outlineLvl w:val="2"/></w:pPr><w:rPr><w:b/><w:color w:val="222222"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="TOC1"><w:name w:val="toc 1"/><w:basedOn w:val="Normal"/><w:pPr><w:tabs><w:tab w:val="right" w:leader="dot" w:pos="' . $larg . '"/></w:tabs><w:spacing w:before="110" w:after="40" w:line="280" w:lineRule="auto"/></w:pPr><w:rPr><w:b/><w:color w:val="111111"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="TOC2"><w:name w:val="toc 2"/><w:basedOn w:val="Normal"/><w:pPr><w:tabs><w:tab w:val="right" w:leader="dot" w:pos="' . $larg . '"/></w:tabs><w:spacing w:before="30" w:after="40" w:line="280" w:lineRule="auto"/><w:ind w:left="450"/></w:pPr><w:rPr><w:color w:val="111111"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:style>'
            . '</w:styles>';
    }

    private function buildContentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Default Extension="png" ContentType="image/png"/>'
            . '<Default Extension="jpg" ContentType="image/jpeg"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            . '<Override PartName="/word/settings.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.settings+xml"/>'
            . '<Override PartName="/word/header_abnt.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>'
            . '<Override PartName="/word/header_vazio.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>'
            . '</Types>';
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>';
    }

    private function buildDocumentRelsXml(): string
    {
        $extra = '';
        foreach ($this->imagens as $rId => $img) {
            $extra .= "<Relationship Id=\"{$rId}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/image\" Target=\"{$img['target']}\"/>";
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header_abnt.xml"/>'
            . '<Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/settings" Target="settings.xml"/>'
            . '<Relationship Id="rId5" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header_vazio.xml"/>'
            . $extra . '</Relationships>';
    }

    private function esc(string $v): string { return htmlspecialchars($v, ENT_XML1 | ENT_COMPAT, 'UTF-8'); }
}

// ---------------------------------------------------------------------------
// 2. GERAR PDF (DOMPDF 2 PASSAGENS COM SUMÁRIO PAGINADO E DIVISÓRIAS #0F2B4C)
// ---------------------------------------------------------------------------
function gerarDataUriJpegParaPdf(string $absPath): ?string
{
    if (!is_file($absPath)) {
        return null;
    }
    $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
    if ($ext === 'jpg' || $ext === 'jpeg') {
        return 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($absPath));
    }
    if (function_exists('imagecreatefrompng')) {
        $im = @imagecreatefrompng($absPath);
        if ($im) {
            $w = imagesx($im);
            $h = imagesy($im);
            $bg = imagecreatetruecolor($w, $h);
            imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255));
            imagecopy($bg, $im, 0, 0, 0, 0, $w, $h);
            ob_start();
            imagejpeg($bg, null, 92);
            $jpg = (string) ob_get_clean();
            imagedestroy($im);
            imagedestroy($bg);
            return 'data:image/jpeg;base64,' . base64_encode($jpg);
        }
    }
    return 'data:image/png;base64,' . base64_encode((string) file_get_contents($absPath));
}

function buildManualHtml(array $manual, string $baseDir, array $tocPaginas, string $fontePdf): string
{
    $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $meta = $manual['meta'];
    $capitulos = $manual['capitulos'] ?? [];
    $orgaoComSigla = mb_strtoupper($meta['orgao'], 'UTF-8') . " ({$meta['sigla']})";
    $localUpper = mb_strtoupper($meta['local'], 'UTF-8');
    $ano = (string) $meta['ano'];
    $fontePadrao = $meta['fonte_padrao'] ?? "Fonte: {$meta['sigla']} / SIGMA ({$ano}).";

    $sumarioRows = '';
    foreach ($capitulos as $cap) {
        $sumarioRows .= '<tr class="sumario-cap" data-no-num="1"><td class="sumario-tit" data-no-num="1">' . $e("{$cap['codigo']} " . mb_strtoupper($cap['titulo'], 'UTF-8')) . '</td><td class="sumario-pag" data-no-num="1">' . $e((string)($tocPaginas[$cap['id']] ?? '00')) . '</td></tr>';
        foreach ($cap['secoes'] as $sec) {
            $sumarioRows .= '<tr class="sumario-sub" data-no-num="1"><td class="sumario-tit" data-no-num="1">' . $e("{$sec['codigo']} {$sec['titulo']}") . '</td><td class="sumario-pag" data-no-num="1">' . $e((string)($tocPaginas[$sec['id']] ?? '00')) . '</td></tr>';
        }
    }

    $capsHtml = '';
    $figNum = 0;
    $quadroNum = 0;
    foreach ($capitulos as $cap) {
        $roteiro = '';
        foreach ($cap['secoes'] as $sec) {
            $roteiro .= '<div class="divisoria-roteiro-item" data-no-num="1">' . $e("{$sec['codigo']} {$sec['titulo']}") . '</div>';
        }
        $capsHtml .= '<div class="divisoria" data-divisoria-bg="1" data-toc-id="' . $e($cap['id']) . '" data-no-num="1">'
            . '<table class="divisoria-tabela" data-no-num="1">'
            . '<tr><td class="divisoria-topo" data-no-num="1"><div class="divisoria-entidade" data-no-num="1">' . $e($orgaoComSigla) . '</div><div class="divisoria-rotulo" data-no-num="1">' . $e($cap['rotulo']) . '</div><div class="divisoria-fio" data-no-num="1"></div></td></tr>'
            . '<tr><td class="divisoria-centro" data-no-num="1"><h1 class="divisoria-titulo" data-no-num="1">' . $e(mb_strtoupper($cap['titulo'], 'UTF-8')) . '</h1><div class="divisoria-roteiro" data-no-num="1"><div class="divisoria-roteiro-label" data-no-num="1">Seções do capítulo</div>' . $roteiro . '</div></td></tr>'
            . '<tr><td class="divisoria-rodape" data-no-num="1">' . $e("{$meta['titulo']} — {$meta['subtitulo']}") . '</td></tr>'
            . '</table></div><div class="capitulo-corpo">';

        foreach ($cap['secoes'] as $idxSec => $sec) {
            $cls = $idxSec === 0 ? 'abnt-sec2 primeira' : 'abnt-sec2';
            $capsHtml .= '<h2 class="' . $cls . '" data-toc-id="' . $e($sec['id']) . '">' . $e("{$sec['codigo']} {$sec['titulo']}") . '</h2>';
            foreach ($sec['blocos'] ?? [] as $b) {
                $t = $b['tipo'] ?? 'paragrafo';
                if ($t === 'subtitulo') {
                    $capsHtml .= '<h3 class="abnt-sec3">' . $e((string) $b['texto']) . '</h3>';
                } elseif ($t === 'paragrafo') {
                    $capsHtml .= '<p class="abnt">' . $e((string) $b['texto']) . '</p>';
                } elseif ($t === 'nota') {
                    $capsHtml .= '<div class="nota-padrao">' . $e((string) $b['texto']) . '</div>';
                } elseif ($t === 'lista') {
                    $capsHtml .= '<ul class="abnt-lista">';
                    foreach ($b['itens'] ?? [] as $it) {
                        $capsHtml .= '<li>' . $e((string) $it) . '</li>';
                    }
                    $capsHtml .= '</ul>';
                } elseif ($t === 'passos') {
                    $capsHtml .= '<ol class="abnt-passos">';
                    foreach ($b['itens'] ?? [] as $it) {
                        $capsHtml .= '<li>' . $e((string) $it) . '</li>';
                    }
                    $capsHtml .= '</ol>';
                } elseif ($t === 'figura') {
                    $figNum++;
                    $uri = gerarDataUriJpegParaPdf($baseDir . '/' . ltrim((string) $b['arquivo'], '/'));
                    if ($uri) {
                        $capsHtml .= '<div class="bloco-figura"><div class="legenda-tabela">' . $e("Figura {$figNum} – {$b['legenda']}") . '</div>'
                            . '<div class="figura-box"><img src="' . $uri . '" alt="' . $e((string) $b['legenda']) . '"></div>'
                            . '<div class="fonte-tabela">' . $e($b['fonte'] ?? $fontePadrao) . '</div></div>';
                    }
                } elseif ($t === 'quadro') {
                    $quadroNum++;
                    $cols = $b['colunas'] ?? ['Elemento', 'Descrição / Função'];
                    $pesos = $b['larguras_pct'] ?? [30, 70];
                    $ths = '';
                    foreach ($cols as $i => $c) {
                        $ths .= '<th style="width: ' . (int)($pesos[$i] ?? 50) . '%;">' . $e($c) . '</th>';
                    }
                    $trs = '';
                    foreach ($b['linhas'] ?? [] as $l) {
                        $tds = '';
                        foreach ($l as $ci => $v) {
                            $tds .= '<td>' . ($ci === 0 ? '<strong>' . $e((string)$v) . '</strong>' : $e((string)$v)) . '</td>';
                        }
                        $trs .= "<tr>{$tds}</tr>";
                    }
                    $capsHtml .= '<div class="legenda-tabela">' . $e("Quadro {$quadroNum} – {$b['titulo']}") . '</div>'
                        . '<table class="abnt-quadro"><thead><tr>' . $ths . '</tr></thead><tbody>' . $trs . '</tbody></table>'
                        . '<div class="fonte-tabela">' . $e($b['fonte'] ?? $fontePadrao) . '</div>';
                }
            }
        }
        $capsHtml .= '</div>';
    }

    $dataAtual = date('d/m/Y H:i');
    $totalCaps = count($capitulos);

    return <<<HTML
<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><title>{$e($meta['titulo'])}</title><style>
@page { size: A4 portrait; margin: 30mm 20mm 20mm 30mm; }
body { font-family: "{$fontePdf}", sans-serif; font-size: 12pt; line-height: 1.5; color: #111; margin: 0; }
.capa, .folha-rosto { page-break-after: always; }
table.pagina-pre { width: 100%; height: 236mm; border-collapse: collapse; }
table.pagina-pre td { padding: 0; border: none; }
.pre-topo { vertical-align: top; text-align: center; height: 34mm; }
.folha-rosto .pre-topo { height: 22mm; }
.pre-centro { vertical-align: middle; text-align: center; height: 176mm; }
.pre-rosto-corpo { vertical-align: middle; text-align: center; height: 184mm; }
.pre-rodape { vertical-align: bottom; text-align: center; height: 26mm; font-size: 12pt; line-height: 1.35; }
.orgao-capa { font-size: 12pt; font-weight: bold; text-transform: uppercase; }
.unidade-capa { font-size: 11pt; margin-top: 4pt; }
.titulo-capa { font-size: 16pt; font-weight: bold; text-transform: uppercase; margin: 0 0 10pt 0; }
.subtitulo-capa { font-size: 13pt; font-weight: bold; }
.natureza-abnt { margin: 14mm 0 14mm 6.2cm; text-align: justify; font-size: 10pt; line-height: 1.25; color: #222; }
.ficha-titulo { font-size: 10pt; font-weight: bold; text-transform: uppercase; text-align: left; margin: 0 0 4pt 0; }
.sumario { padding-top: 2mm; }
.sumario-titulo { font-size: 12pt; font-weight: bold; text-transform: uppercase; text-align: center; margin: 0 0 12mm 0; }
table.sumario-tabela { width: 100%; border-collapse: collapse; }
table.sumario-tabela td { padding: 3.5pt 0 2.5pt 0; font-size: 12pt; border-bottom: 0.75pt dotted #888; }
table.sumario-tabela tr.sumario-cap td { font-weight: bold; padding-top: 8pt; }
table.sumario-tabela tr.sumario-sub td.sumario-tit { padding-left: 8mm; color: #222; }
table.sumario-tabela td.sumario-pag { width: 14mm; text-align: right; }
.divisoria { page-break-before: always; page-break-after: always; color: #fff; }
table.divisoria-tabela { width: 100%; height: 236mm; border-collapse: collapse; }
table.divisoria-tabela td { border: none; color: #fff; }
.divisoria-topo { vertical-align: top; padding: 2mm 4mm 0 4mm; height: 40mm; }
.divisoria-entidade { font-size: 9.5pt; letter-spacing: 1px; text-transform: uppercase; color: #b8cce0; margin-bottom: 8mm; }
.divisoria-rotulo { font-size: 14pt; font-weight: bold; letter-spacing: 2px; text-transform: uppercase; margin-bottom: 4mm; }
.divisoria-fio { width: 42mm; border-top: 1.5pt solid #6c90b8; }
.divisoria-centro { vertical-align: middle; padding: 2mm 4mm; height: 158mm; }
.divisoria-titulo { font-size: 25pt; font-weight: bold; text-transform: uppercase; line-height: 1.2; margin: 0 0 12mm 0; }
.divisoria-roteiro { border-left: 2pt solid #6c90b8; padding-left: 6mm; margin-top: 4mm; }
.divisoria-roteiro-label { font-size: 9pt; letter-spacing: 1.5px; text-transform: uppercase; color: #b8cce0; margin-bottom: 3mm; }
.divisoria-roteiro-item { font-size: 12pt; line-height: 1.5; color: #eef4fa; }
.divisoria-rodape { vertical-align: bottom; padding: 0 4mm 2mm 4mm; height: 22mm; font-size: 9.5pt; color: #b8cce0; }
h2.abnt-sec2 { font-size: 12pt; font-weight: bold; margin: 16pt 0 8pt 0; page-break-after: avoid; }
h2.abnt-sec2.primeira { margin-top: 0; }
h3.abnt-sec3 { font-size: 12pt; font-weight: bold; color: #222; margin: 12pt 0 6pt 0; page-break-after: avoid; }
p.abnt { font-size: 12pt; line-height: 1.5; text-indent: 1.25cm; text-align: justify; margin: 0 0 6pt 0; }
.nota-padrao { font-size: 10pt; color: #444; font-style: italic; margin: 0 0 8pt 0; }
ul.abnt-lista { margin: 4pt 0 8pt 1.25cm; padding: 0 0 0 6mm; font-size: 12pt; line-height: 1.5; }
ul.abnt-lista li { margin-bottom: 3pt; text-align: justify; }
ol.abnt-passos { margin: 3pt 0 6pt 0.9cm; padding: 0 0 0 5mm; font-size: 11.5pt; line-height: 1.38; }
ol.abnt-passos li { margin-bottom: 3pt; text-align: justify; }
.bloco-figura { page-break-inside: avoid; margin: 5pt 0 6pt 0; }
.figura-box { text-align: center; margin: 3pt 0; }
.figura-box img { max-width: 100%; max-height: 76mm; height: auto; border: 0.75pt solid #cbd5e1; }
.legenda-tabela { font-size: 10pt; font-weight: bold; line-height: 1.2; margin: 6pt 0 3pt 0; page-break-after: avoid; }
.fonte-tabela { font-size: 9.5pt; line-height: 1.15; color: #333; margin: 2pt 0 7pt 0; page-break-before: avoid; }
table.abnt-quadro { width: 100%; border-collapse: collapse; }
table.abnt-quadro thead { display: table-header-group; }
table.abnt-quadro th, table.abnt-quadro td { border: 0.75pt solid #333; padding: 5pt 6pt; font-size: 10pt; line-height: 1.25; vertical-align: middle; text-align: left; }
table.abnt-quadro thead th { text-align: center; background: #efefef; font-weight: bold; }
table.abnt-quadro tbody th { background: #efefef; font-weight: bold; }
</style></head><body>
<div class="capa" data-no-num="1"><table class="pagina-pre" data-no-num="1">
<tr><td class="pre-topo" data-no-num="1"><div class="orgao-capa">{$e($orgaoComSigla)}</div><div class="unidade-capa">{$e($meta['unidade'])}</div></td></tr>
<tr><td class="pre-centro" data-no-num="1"><div class="titulo-capa">{$e(mb_strtoupper($meta['titulo'], 'UTF-8'))}</div><div class="subtitulo-capa">{$e($meta['subtitulo'])}</div></td></tr>
<tr><td class="pre-rodape" data-no-num="1"><div>{$e($localUpper)}</div><div>{$e($ano)}</div></td></tr>
</table></div>
<div class="folha-rosto" data-no-num="1"><table class="pagina-pre" data-no-num="1">
<tr><td class="pre-topo" data-no-num="1"><div class="orgao-capa">{$e($orgaoComSigla)}</div></td></tr>
<tr><td class="pre-rosto-corpo" data-no-num="1"><div class="titulo-capa" style="font-size:14pt;">{$e(mb_strtoupper($meta['titulo'], 'UTF-8'))}</div><div class="subtitulo-capa" style="font-size:12pt;">{$e($meta['subtitulo'])}</div>
<div class="natureza-abnt" data-no-num="1">{$e($meta['nota_natureza'])}</div>
<div class="ficha-titulo" data-no-num="1">Ficha Técnica do Manual</div>
<table class="abnt-quadro" data-no-num="1"><tbody>
<tr><th style="width:32%;">Sistema</th><td>{$e($meta['sistema'])}</td></tr>
<tr><th>Órgão</th><td>{$e($orgaoComSigla)}</td></tr>
<tr><th>Unidade Coordenadora</th><td>{$e($meta['unidade'])}</td></tr>
<tr><th>Versão do Sistema</th><td>{$e($meta['versao_sistema'])}</td></tr>
<tr><th>Abrangência Documentada</th><td>{$e($meta['abrangencia'] ?? "{$totalCaps} capítulo(s) publicado(s)")}</td></tr>
<tr><th>Data de Atualização</th><td>{$e($dataAtual)}</td></tr>
</tbody></table></td></tr>
<tr><td class="pre-rodape" data-no-num="1"><div>{$e($localUpper)}</div><div>{$e($ano)}</div></td></tr>
</table></div>
<div class="sumario" data-no-num="1"><h1 class="sumario-titulo" data-no-num="1">SUMÁRIO</h1><table class="sumario-tabela" data-no-num="1"><tbody>{$sumarioRows}</tbody></table></div>
{$capsHtml}
</body></html>
HTML;
}

function buildManualPdf(array $manual, string $baseDir, string $repoRoot, string $outputPath): int
{
    $fontDir = $repoRoot . '/back-end/storage/fonts';
    $libDir = $repoRoot . '/back-end/resources/fonts/liberation';
    $tocPaginas = [];
    $pdfBytes = '';

    for ($pass = 1; $pass <= 3; $pass++) {
        $options = new Options();
        $options->set('fontDir', $fontDir);
        $options->set('fontCache', $fontDir);
        $options->set('tempDir', sys_get_temp_dir());
        $options->set('chroot', $repoRoot);
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'Arial');

        $dompdf = new Dompdf($options);
        $fm = $dompdf->getFontMetrics();
        $fonteBase = 'DejaVu Sans';
        if (is_file($libDir . '/LiberationSans-Regular.ttf')) {
            foreach ([
                ['normal', 'normal', 'LiberationSans-Regular.ttf'],
                ['bold', 'normal', 'LiberationSans-Bold.ttf'],
                ['normal', 'italic', 'LiberationSans-Italic.ttf'],
                ['bold', 'italic', 'LiberationSans-BoldItalic.ttf'],
            ] as $v) {
                $fm->registerFont(['family' => 'Arial', 'weight' => $v[0], 'style' => $v[1]], 'file://' . str_replace('\\', '/', $libDir . '/' . $v[2]));
            }
            $fonteBase = 'Arial';
        }

        $html = buildManualHtml($manual, $baseDir, $tocPaginas, $fonteBase);
        $tocFisicas = [];
        $semNum = [];
        $divPintadas = [];
        $wPt = 595.28;
        $hPt = 841.89;
        $m2cm = 56.69;
        $rgb = [15 / 255, 43 / 255, 76 / 255];

        $callbacks = [[
            'event' => 'begin_frame',
            'f' => static function (Frame $frame, Canvas $canvas) use (&$tocFisicas, &$semNum, &$divPintadas, $wPt, $hPt, $rgb): void {
                $node = $frame->get_node();
                if (!$node || !method_exists($node, 'getAttribute')) return;
                $pg = $canvas->get_page_number();
                if ($node->getAttribute('data-divisoria-bg') === '1' && !isset($divPintadas[$pg])) {
                    $divPintadas[$pg] = true;
                    $canvas->filled_rectangle(0, 0, $wPt, $hPt, $rgb);
                }
                $tid = (string) $node->getAttribute('data-toc-id');
                if ($tid !== '' && !isset($tocFisicas[$tid])) $tocFisicas[$tid] = $pg;
                if ($node->getAttribute('data-no-num') === '1') $semNum[$pg] = true;
            },
        ]];
        if ($pass > 1) {
            $callbacks[] = [
                'event' => 'end_document',
                'f' => static function (int $pg, int $tot, Canvas $canvas, FontMetrics $fms) use (&$semNum, $fonteBase, $wPt, $m2cm): void {
                    if ($pg <= 1 || isset($semNum[$pg])) return;
                    $num = (string) ($pg - 1);
                    $font = $fms->getFont($fonteBase, 'normal') ?: $fms->getFont('DejaVu Sans', 'normal');
                    $wTxt = $fms->getTextWidth($num, $font, 10.0);
                    $canvas->text($wPt - $m2cm - $wTxt, $m2cm - 10.0, $num, $font, 10.0, [0.07, 0.07, 0.07]);
                },
            ];
        }

        $dompdf->setCallbacks($callbacks);
        $dompdf->setPaper('a4', 'portrait');
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();

        $novas = [];
        foreach ($tocFisicas as $id => $p) {
            $novas[$id] = max(1, $p - 1);
        }
        $pdfBytes = $dompdf->output();
        if ($pass > 1 && $novas === $tocPaginas) {
            break;
        }
        $tocPaginas = $novas;
    }

    file_put_contents($outputPath, $pdfBytes);
    return $dompdf->getCanvas()->get_page_count();
}

$docxOut = $baseDir . '/Manual_Operacional_SIGMA_PGE-MA.docx';
$pdfOut = $baseDir . '/Manual_Operacional_SIGMA_PGE-MA.pdf';

(new ManualUsuarioDocxBuilder())->build($manual, $baseDir, $docxOut);
$totalPags = buildManualPdf($manual, $baseDir, $repoRoot, $pdfOut);

echo "DOCX gerado: {$docxOut} (" . filesize($docxOut) . " bytes)\n";
echo "PDF gerado:  {$pdfOut} (" . filesize($pdfOut) . " bytes) | TOTAL DE PAGINAS: {$totalPags}\n";
