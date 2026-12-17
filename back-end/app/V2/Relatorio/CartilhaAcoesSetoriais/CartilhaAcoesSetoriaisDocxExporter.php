<?php

declare(strict_types=1);

namespace App\V2\Relatorio\CartilhaAcoesSetoriais;

use RuntimeException;
use ZipArchive;

/**
 * Gera o arquivo DOCX (OOXML padrão Word) da Cartilha de Ações Setoriais no padrão editorial ABNT
 * idêntico ao Documento Final do Planejamento Estratégico:
 * - Capa (pgNumType start=0, sem página par em branco), Folha de Rosto/Ficha Técnica e Sumário com pontilhado líder + campo TOC
 * - Divisórias full-bleed (#0F2B4C) em página única garantida (header_vazio 1pt + alturas exatas com folga >= 900 dxa)
 * - Corpo ABNT (Arial 12pt, margens 3cm/2cm, numeração superior direita via header_abnt.xml, tabelas IBGE e quadros fechados)
 * - Suporte a Paisagem (padrão) e Retrato.
 */
class CartilhaAcoesSetoriaisDocxExporter
{
    private const NS_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const COR_DIVISORIA = '0F2B4C';
    private const COR_DIVISORIA_ACENTO = '6C90B8';
    private const A4_W_DXA = 11906;
    private const A4_H_DXA = 16838;
    private const MARGEM_3CM_DXA = 1701;
    private const MARGEM_2CM_DXA = 1134;
    private const LARGURA_UTIL_DXA = 9071;

    public function exportToTempFile(array $cartilha): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'petrvs_cartilha_abnt_');
        if ($tempPath === false) {
            throw new RuntimeException('Não foi possível criar arquivo temporário para o DOCX da cartilha.');
        }

        $docxPath = $tempPath . '.docx';
        @unlink($tempPath);

        $zip = new ZipArchive();
        if ($zip->open($docxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível inicializar pacote OOXML (.docx).');
        }

        $layout = $this->resolverLayout($cartilha['opcoes_documento'] ?? []);

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('word/_rels/document.xml.rels', $this->buildDocumentRelsXml());
        $zip->addFromString('word/styles.xml', $this->buildStylesXml($layout));
        $zip->addFromString('word/settings.xml', $this->buildSettingsXml());
        $zip->addFromString('word/header_abnt.xml', $this->buildHeaderAbntXml());
        $zip->addFromString('word/header_vazio.xml', $this->buildHeaderVazioXml());
        $zip->addFromString('word/document.xml', $this->buildDocumentXml($cartilha, $layout));

        $zip->close();

        return $docxPath;
    }

    private function buildDocumentXml(array $cartilha, array $layout): string
    {
        $entidade = $cartilha['entidade'] ?? [];
        $entidadeNome = (string) ($entidade['nome'] ?? 'Procuradoria Geral do Estado do Maranhão');
        $entidadeSigla = (string) ($entidade['sigla'] ?? 'PGE-MA');
        $orgaoUpper = mb_strtoupper($entidadeNome, 'UTF-8');
        $orgaoComSigla = $orgaoUpper . ($entidadeSigla !== '' ? " ({$entidadeSigla})" : '');
        $localUpper = mb_strtoupper((string) ($cartilha['local_emissao'] ?? $entidade['local_emissao'] ?? 'SÃO LUÍS – MA'), 'UTF-8');
        $anoEmissao = (string) ($cartilha['ano_emissao'] ?? date('Y'));
        $fonteRodape = (string) ($cartilha['fonte'] ?? ('Fonte: ' . ($entidadeSigla ?: $entidadeNome) . " / SIGMA ({$anoEmissao})."));

        $tituloDocumento = (string) ($cartilha['titulo'] ?? 'Cartilha de Ações Setoriais');
        $subtitulo = (string) ($cartilha['subtitulo'] ?? ($cartilha['abrangencia_label'] ?? 'Escopo Institucional'));
        $unidadeRaiz = $cartilha['unidade_raiz'] ?? null;
        $capitulos = $cartilha['capitulos'] ?? CartilhaAcoesSetoriaisDataProvider::estruturaCapitulos();

        $body = '';
        $body .= $this->buildCapaSection($tituloDocumento, $subtitulo, $unidadeRaiz, $orgaoComSigla, $localUpper, $anoEmissao, $layout);
        $body .= $this->buildFolhaRostoSection($cartilha, $tituloDocumento, $subtitulo, $orgaoComSigla, $localUpper, $anoEmissao, $layout);
        $body .= $this->buildSumarioSection($capitulos, $layout);

        $tabelaNum = 0;
        $quadroNum = 0;
        $body .= $this->buildCapitulo1($cartilha, $capitulos[0], $tituloDocumento, $subtitulo, $orgaoComSigla, $fonteRodape, $layout, $tabelaNum);
        $body .= $this->buildCapitulo2($cartilha, $capitulos[1], $tituloDocumento, $subtitulo, $orgaoComSigla, $fonteRodape, $layout, $quadroNum);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="' . self::NS_W . '" xmlns:r="' . self::NS_R . '">'
            . '<w:body>'
            . $body
            . $this->sectPrAbntNumerado($layout)
            . '</w:body></w:document>';
    }

    private function buildCapitulo1(
        array $cartilha,
        array $cap1,
        string $tituloDoc,
        string $subtitulo,
        string $orgaoComSigla,
        string $fonteRodape,
        array $layout,
        int &$tabelaNum
    ): string {
        $larg = $layout['larguraUtil'];
        $totais = $cartilha['totais'] ?? ['unidades' => 0, 'planos' => 0, 'eixos' => 0, 'metas' => 0, 'acoes' => 0, 'subacoes' => 0, 'progresso_medio' => 0];
        $metasPorEixo = $cartilha['metas_por_eixo'] ?? [];
        $progGeral = number_format((float) ($totais['progresso_medio'] ?? 0), 1, ',', '.') . '%';

        $xml = $this->buildDivisoriaCapituloSection($tituloDoc, $subtitulo, $cap1, $orgaoComSigla, $layout);

        $xml .= $this->heading2('1.1 Panorama Consolidado das Metas Pactuadas', true);
        $xml .= $this->bodyParagraph('Este capítulo consolida as metas estratégicas (Resultados-Chave / KRs) formalmente vinculadas aos Planos de Ação Setorial do escopo selecionado, organizadas por Eixo Temático e Objetivo Estratégico. A visão consolidada permite aos gestores e equipes acompanhar o alinhamento entre a estratégia institucional e os compromissos operacionais da unidade.');

        $tabelaNum++;
        $xml .= $this->legenda("Tabela {$tabelaNum} – Indicadores consolidados da Cartilha de Ações Setoriais");
        $wInd = $this->scaleWidths([6100, 2971], $larg);
        $indRows = [
            [$this->cellParagraph('Eixos Temáticos Estratégicos Mobilizados'), $this->cellParagraph((string) ($totais['eixos'] ?? 0), ['align' => 'center'])],
            [$this->cellParagraph('Metas Pactuadas (Resultados-Chave / KRs)'), $this->cellParagraph((string) ($totais['metas'] ?? 0), ['bold' => true, 'align' => 'center'])],
            [$this->cellParagraph('Ações Setoriais Desdobradas'), $this->cellParagraph((string) ($totais['acoes'] ?? 0), ['bold' => true, 'align' => 'center'])],
            [$this->cellParagraph('Detalhamentos Metodológicos / Subações Operacionais'), $this->cellParagraph((string) ($totais['subacoes'] ?? 0), ['align' => 'center'])],
            [$this->cellParagraph('Progresso Médio de Execução Apurado'), $this->cellParagraph($progGeral, ['bold' => true, 'align' => 'center'])],
        ];
        $xml .= $this->richDataTable(['Indicador de Monitoramento Setorial', 'Valor Apurado'], $indRows, $wInd, false);
        $xml .= $this->fonte($fonteRodape);

        $krsComAcoes = $this->coletarAncorasKrDisponiveis($cartilha['unidades'] ?? []);

        $xml .= $this->heading2('1.2 Detalhamento das Metas (KRs) por Eixo Temático');
        $exibirColunaUnidades = ((int) ($totais['unidades'] ?? 0)) > 1;
        if (!empty($metasPorEixo)) {
            $wMeta = $exibirColunaUnidades
                ? $this->scaleWidths([1150, 2200, 3421, 650, 950, 700], $larg)
                : $this->scaleWidths([1150, 2550, 4021, 650, 700], $larg);
            $hdrMeta = $exibirColunaUnidades
                ? ['Código', 'Objetivo Estratégico', 'Meta Pactuada (KR)', 'Ações', 'Unidades', 'Execução']
                : ['Código', 'Objetivo Estratégico', 'Meta Pactuada (KR)', 'Ações', 'Execução'];

            foreach ($metasPorEixo as $eixo) {
                $xml .= $this->heading3("{$eixo['nome']} (" . $this->plural((int) $eixo['qtd_metas'], 'meta', 'metas') . ' · ' . $this->plural((int) $eixo['qtd_acoes'], 'ação', 'ações') . ')');
                $tabelaNum++;
                $xml .= $this->legenda("Tabela {$tabelaNum} – Metas pactuadas vinculadas ao {$eixo['nome']}");
                $rows = [];
                foreach ($eixo['metas'] ?? [] as $m) {
                    $prog = number_format((float) ($m['progresso_medio'] ?? 0), 1, ',', '.') . '%';
                    $anchor = $this->krAnchorSlug((string) ($m['codigo'] ?? ''));
                    $colQtdAcoes = ($anchor !== '' && isset($krsComAcoes[$anchor]))
                        ? $this->cellHyperlinkParagraph((string) $m['qtd_acoes'], $anchor)
                        : $this->cellParagraph((string) $m['qtd_acoes'], ['align' => 'center']);
                    $linha = [
                        $this->cellParagraph((string) $m['codigo'], ['bold' => true, 'align' => 'center']),
                        $this->cellParagraph((string) $m['objetivo_nome']),
                        $this->cellParagraph((string) $m['nome']),
                        $colQtdAcoes,
                    ];
                    if ($exibirColunaUnidades) {
                        $linha[] = $this->cellParagraph((string) $m['unidades_siglas'], ['align' => 'center']);
                    }
                    $linha[] = $this->cellParagraph($prog, ['align' => 'center']);
                    $rows[] = $linha;
                }
                $xml .= $this->richDataTable($hdrMeta, $rows, $wMeta, false);
                $xml .= $this->fonte($fonteRodape);
            }
        } else {
            $xml .= $this->notaPadrao('Nenhuma meta pactuada encontrada para os filtros selecionados.');
        }

        $xml .= $this->sectionBreakParagraph($this->sectPrAbntNumerado($layout));

        return $xml;
    }

    private function buildCapitulo2(
        array $cartilha,
        array $cap2,
        string $tituloDoc,
        string $subtitulo,
        string $orgaoComSigla,
        string $fonteRodape,
        array $layout,
        int &$quadroNum
    ): string {
        $larg = $layout['larguraUtil'];
        $unidades = $cartilha['unidades'] ?? [];
        $governanca = $cartilha['governanca_unidades'] ?? [];

        $xml = $this->buildDivisoriaCapituloSection($tituloDoc, $subtitulo, $cap2, $orgaoComSigla, $layout);

        $xml .= $this->heading2('2.1 Matriz Operacional de Execução (O Quê, Como, Quando e Com Quem)', true);
        $xml .= $this->bodyParagraph('Este capítulo detalha o caderno prático de execução de cada unidade, relacionando as ações setoriais, suas subações ou diretrizes metodológicas (como fazer), os prazos e marcos de cumprimento (quando fazer) e a estrutura de governança, papéis e coexecutores envolvidos (com quem fazer).');

        if (!empty($unidades)) {
            $wAcoes = $this->scaleWidths([820, 1995, 3630, 1090, 1536], $larg);
            $ancorasEmitidas = [];
            $bookmarkSeq = 100;
            foreach ($unidades as $unidade) {
                foreach ($unidade['planos'] ?? [] as $plano) {
                    $xml .= $this->heading3("{$unidade['sigla']} – {$unidade['nome']} · Plano #{$plano['numero']}");
                    $xml .= $this->notaPadrao("Plano: {$plano['nome']} · Vigência: {$plano['vigencia']} · Gestor Titular: {$unidade['gestor']} · Total: " . $this->plural((int) $plano['qtd_acoes'], 'ação', 'ações'));

                    $quadroNum++;
                    $xml .= $this->legenda("Quadro {$quadroNum} – Matriz operacional de ações e subações da unidade {$unidade['sigla']} (Plano #{$plano['numero']})");

                    $rows = [];
                    foreach ($plano['acoes'] ?? [] as $acao) {
                        $krCodigo = (string) ($acao['kr_codigo'] ?? '—');
                        $anchor = $this->krAnchorSlug($krCodigo);
                        $colKrOpts = ['bold' => true, 'align' => 'center'];
                        if ($anchor !== '' && !isset($ancorasEmitidas[$anchor])) {
                            $ancorasEmitidas[$anchor] = true;
                            $colKrOpts['bookmark'] = ['id' => $bookmarkSeq++, 'name' => $anchor];
                        }
                        $colKr = $this->cellParagraph($krCodigo, $colKrOpts);
                        if (!empty($acao['pilar'])) {
                            $colKr .= $this->cellParagraph((string) $acao['pilar'], ['align' => 'center', 'size' => 17, 'color' => '444444']);
                        }

                        $colAcao = $this->cellParagraph((string) ($acao['acao'] ?? ''), ['bold' => true]);
                        if (!empty($acao['processo_sei'])) {
                            $colAcao .= $this->cellParagraph("Processo SEI: {$acao['processo_sei']}", ['size' => 17, 'color' => '444444']);
                        }

                        $colComo = !empty($acao['como'])
                            ? $this->cellParagraph((string) $acao['como'])
                            : $this->cellParagraph('Execução conforme diretriz da ação principal.', ['italic' => true, 'color' => '444444', 'size' => 18]);

                        foreach ($acao['subacoes'] ?? [] as $sub) {
                            $txtSub = '• ' . (string) ($sub['acao'] ?? '');
                            if (!empty($sub['como'])) {
                                $txtSub .= ' — ' . $sub['como'];
                            }
                            if (!empty($sub['quando'])) {
                                $txtSub .= ' (' . $sub['quando'] . ')';
                            }
                            $colComo .= $this->cellParagraph($txtSub, ['size' => 17, 'leftIndent' => 160]);
                        }

                        $colQuando = $this->cellParagraph((string) ($acao['quando'] ?? '—'), ['align' => 'center']);
                        if (!empty($acao['status_execucao'])) {
                            $colQuando .= $this->cellParagraph((string) $acao['status_execucao'], ['align' => 'center', 'size' => 17, 'color' => '444444']);
                        }

                        $colComQuem = $this->cellParagraph((string) ($acao['com_quem'] ?? '—'), ['align' => 'center']);

                        $rows[] = [$colKr, $colAcao, $colComo, $colQuando, $colComQuem];
                    }

                    $xml .= $this->richDataTable(
                        ['Meta (KR)', 'Ação (O Quê)', 'Subação / Metodologia (Como)', 'Quando (Prazo)', 'Com Quem (Responsáveis)'],
                        $rows,
                        $wAcoes,
                        true
                    );
                    $xml .= $this->fonte($fonteRodape);
                }
            }
        } else {
            $xml .= $this->notaPadrao('Nenhuma ação setorial localizada para os critérios informados.');
        }

        $xml .= $this->heading2('2.2 Governança e Articulação entre Unidades');
        if (!empty($governanca)) {
            $quadroNum++;
            $xml .= $this->legenda("Quadro {$quadroNum} – Síntese de governança setorial, gestores titulares e unidades parceiras");
            $wGov = $this->scaleWidths([900, 2200, 1850, 720, 720, 2681], $larg);
            $govRows = [];
            foreach ($governanca as $g) {
                $govRows[] = [
                    $this->cellParagraph((string) $g['sigla'], ['bold' => true, 'align' => 'center']),
                    $this->cellParagraph((string) $g['nome']),
                    $this->cellParagraph((string) $g['gestor'], ['align' => 'center']),
                    $this->cellParagraph((string) $g['qtd_metas'], ['align' => 'center']),
                    $this->cellParagraph((string) $g['qtd_acoes'], ['align' => 'center']),
                    $this->cellParagraph((string) $g['coexecutores'], ['align' => 'center']),
                ];
            }
            $xml .= $this->richDataTable(['Sigla', 'Unidade Organizacional', 'Gestor Titular', 'Metas', 'Ações', 'Principais Parceiros / Coexecutores'], $govRows, $wGov, true);
            $xml .= $this->fonte($fonteRodape);
        } else {
            $xml .= $this->notaPadrao('Nenhuma unidade com registros de governança no escopo consultado.');
        }

        if (!empty($cartilha['orientacao'])) {
            $xml .= $this->notaPadrao((string) $cartilha['orientacao']);
        }

        return $xml;
    }

    private function resolverLayout(array $opcoes): array
    {
        $orientacao = strtolower((string) ($opcoes['orientacao'] ?? 'paisagem'));
        $paisagem = ($orientacao !== 'retrato');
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

    private function buildCapaSection(
        string $tituloDocumento,
        string $subtitulo,
        ?array $unidade,
        string $orgaoComSigla,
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
            'spaceAfter' => 60,
            'line' => 276,
        ]);
        if ($unidade) {
            $pTopo .= $this->paragraph("{$unidade['sigla']} – {$unidade['nome']}", [
                'size' => 22,
                'align' => 'center',
                'spaceBefore' => 0,
                'spaceAfter' => 0,
                'line' => 276,
            ]);
        }

        $pCentro = $this->paragraph(mb_strtoupper($tituloDocumento, 'UTF-8'), [
            'bold' => true,
            'size' => 32,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => 180,
            'line' => 320,
        ]);
        $pCentro .= $this->paragraph($subtitulo, [
            'bold' => true,
            'size' => 26,
            'align' => 'center',
            'spaceBefore' => 0,
            'spaceAfter' => 0,
            'line' => 300,
        ]);

        $pRodape = $this->paragraph($localUpper, ['size' => 24, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 60, 'line' => 276])
            . $this->paragraph($anoEmissao, ['size' => 24, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 0, 'line' => 276]);

        $h1 = $paisagem ? 1400 : 2200;
        $h2 = $paisagem ? 5900 : 9300;
        $h3 = $paisagem ? 1300 : 2000;

        $tabelaCapa = $this->borderlessLayoutTable($larg, [
            ['height' => $h1, 'rule' => 'exact', 'vAlign' => 'top', 'content' => $pTopo],
            ['height' => $h2, 'rule' => 'exact', 'vAlign' => 'center', 'content' => $pCentro],
            ['height' => $h3, 'rule' => 'exact', 'vAlign' => 'bottom', 'content' => $pRodape],
        ]);

        return $tabelaCapa . $this->sectionBreakParagraph($this->sectPrAbntSemNumero($layout, 0));
    }

    private function buildFolhaRostoSection(
        array $cartilha,
        string $tituloDocumento,
        string $subtitulo,
        string $orgaoComSigla,
        string $localUpper,
        string $anoEmissao,
        array $layout
    ): string {
        $paisagem = $layout['paisagem'];
        $larg = $layout['larguraUtil'];
        $unidadeRaiz = $cartilha['unidade_raiz'] ?? null;
        $totais = $cartilha['totais'] ?? ['unidades' => 0, 'planos' => 0, 'eixos' => 0, 'metas' => 0, 'acoes' => 0, 'progresso_medio' => 0];
        $progGeral = number_format((float) ($totais['progresso_medio'] ?? 0), 1, ',', '.') . '%';

        $pTopo = $this->paragraph($orgaoComSigla, ['bold' => true, 'size' => 24, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 0, 'line' => 276]);

        $miolo = $this->paragraph(mb_strtoupper($tituloDocumento, 'UTF-8'), ['bold' => true, 'size' => 28, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 80, 'line' => 290]);
        $miolo .= $this->paragraph($subtitulo, ['bold' => true, 'size' => 24, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => $paisagem ? 200 : 420, 'line' => 276]);

        $notaNatureza = (string) ($cartilha['apresentacao'] ?? 'Cartilha operacional de metas pactuadas e ações setoriais.');

        $fichaRows = [
            ['Abrangência / Escopo', (string) ($cartilha['abrangencia_label'] ?? 'Institucional')],
        ];
        if ($unidadeRaiz) {
            $fichaRows[] = ['Gestor Titular', (string) ($unidadeRaiz['gestor'] ?? 'Gestor não designado')];
        }
        $fichaRows[] = ['Vigência dos Planos', (string) ($cartilha['periodo'] ?? 'Ciclo 2027–2030') . ' (' . $this->plural((int) ($totais['planos'] ?? 0), 'plano', 'planos') . ' em ' . $this->plural((int) ($totais['unidades'] ?? 0), 'unidade', 'unidades') . ')'];
        $fichaRows[] = ['Síntese Quantitativa', $this->plural((int) ($totais['eixos'] ?? 0), 'eixo temático', 'eixos temáticos') . ' · ' . $this->plural((int) ($totais['metas'] ?? 0), 'meta pactuada', 'metas pactuadas') . ' (KRs) · ' . $this->plural((int) ($totais['acoes'] ?? 0), 'ação setorial', 'ações setoriais')];
        $fichaRows[] = ['Data e Hora de Emissão', (string) ($cartilha['gerado_em'] ?? '')];

        $miolo .= $this->paragraph($notaNatureza, [
            'size' => 20,
            'color' => '222222',
            'leftIndent' => (int) round($larg * 0.36),
            'align' => 'both',
            'spaceBefore' => 0,
            'spaceAfter' => $paisagem ? 200 : 420,
            'line' => 260,
        ]);
        $miolo .= $this->paragraph('FICHA TÉCNICA DA CARTILHA DE AÇÕES SETORIAIS', ['bold' => true, 'size' => 20, 'align' => 'left', 'spaceBefore' => 40, 'spaceAfter' => 80, 'line' => 240]);

        $wCol1 = (int) round($larg * 0.32);
        $miolo .= $this->keyValueTable($fichaRows, [$wCol1, $larg - $wCol1], $paisagem);

        $pRodape = $this->paragraph($localUpper, ['size' => 24, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 60, 'line' => 276])
            . $this->paragraph($anoEmissao, ['size' => 24, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 0, 'line' => 276]);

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
                $fallbackRows .= $this->tocEntryParagraph("{$sub['codigo']} {$sub['titulo']}", (string) $sub['codigo'], $larg, false, 30);
            }
        }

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

        $rPrLabel = '<w:rPr>' . ($isCapitulo ? '<w:b/>' : '') . '<w:color w:val="111111"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr>';
        $rPrRef = '<w:rPr><w:color w:val="444444"/><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr>';

        return '<w:p>' . $pPr
            . '<w:r>' . $rPrLabel . '<w:t xml:space="preserve">' . $this->esc($label) . '</w:t></w:r>'
            . '<w:r>' . $rPrRef . '<w:tab/></w:r>'
            . '<w:r>' . $rPrRef . '<w:t xml:space="preserve">' . $this->esc($ref) . '</w:t></w:r>'
            . '</w:p>';
    }

    private function buildDivisoriaCapituloSection(
        string $tituloDocumento,
        string $subtitulo,
        array $cap,
        string $orgaoComSigla,
        array $layout
    ): string {
        $paisagem = $layout['paisagem'];
        $larg = $layout['pgW'];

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

        $pRodape = $this->paragraph("{$tituloDocumento} — {$subtitulo}", [
            'color' => 'B8CCE0',
            'size' => 19,
            'align' => 'left',
            'spaceBefore' => 0,
            'spaceAfter' => 0,
            'line' => 260,
        ]);

        $shd = '<w:shd w:val="clear" w:color="auto" w:fill="' . self::COR_DIVISORIA . '"/>';

        // Alturas EXATAS com folga de segurança (>= 900 dxa abaixo de pgH) para nunca quebrar em 2 páginas
        $h1 = $paisagem ? 2150 : 3000;
        $h2 = $paisagem ? 7450 : 11000;
        $h3 = $paisagem ? 1400 : 1800;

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

    private function sectionBreakParagraph(string $sectPrXml): string
    {
        return '<w:p><w:pPr><w:spacing w:before="0" w:after="0" w:line="20" w:lineRule="exact"/>' . $sectPrXml . '</w:pPr></w:p>';
    }

    private function sectPrAbntSemNumero(array $layout, ?int $startPage = null): string
    {
        $pgNumXml = $startPage !== null ? "<w:pgNumType w:start=\"{$startPage}\"/>" : '';
        return '<w:sectPr>'
            . '<w:headerReference w:type="default" r:id="rId5"/>'
            . '<w:type w:val="nextPage"/>'
            . "<w:pgSz w:w=\"{$layout['pgW']}\" w:h=\"{$layout['pgH']}\"{$layout['orientAttr']}/>"
            . '<w:pgMar w:top="' . self::MARGEM_3CM_DXA . '" w:right="' . self::MARGEM_2CM_DXA . '" w:bottom="' . self::MARGEM_2CM_DXA . '" w:left="' . self::MARGEM_3CM_DXA . '" w:header="708" w:footer="708"/>'
            . $pgNumXml
            . '</w:sectPr>';
    }

    private function sectPrDivisoria(array $layout): string
    {
        return '<w:sectPr>'
            . '<w:headerReference w:type="default" r:id="rId5"/>'
            . '<w:type w:val="nextPage"/>'
            . "<w:pgSz w:w=\"{$layout['pgW']}\" w:h=\"{$layout['pgH']}\"{$layout['orientAttr']}/>"
            . '<w:pgMar w:top="0" w:right="0" w:bottom="0" w:left="0" w:header="0" w:footer="0"/>'
            . '</w:sectPr>';
    }

    private function sectPrAbntNumerado(array $layout): string
    {
        return '<w:sectPr>'
            . '<w:headerReference w:type="default" r:id="rId2"/>'
            . '<w:type w:val="nextPage"/>'
            . "<w:pgSz w:w=\"{$layout['pgW']}\" w:h=\"{$layout['pgH']}\"{$layout['orientAttr']}/>"
            . '<w:pgMar w:top="' . self::MARGEM_3CM_DXA . '" w:right="' . self::MARGEM_2CM_DXA . '" w:bottom="' . self::MARGEM_2CM_DXA . '" w:left="' . self::MARGEM_3CM_DXA . '" w:header="850" w:footer="567"/>'
            . '</w:sectPr>';
    }

    private function heading2(string $text, bool $primeira = false): string
    {
        return $this->paragraph($text, [
            'style' => 'Heading2',
            'bold' => true,
            'size' => 24,
            'align' => 'left',
            'spaceBefore' => $primeira ? 0 : 280,
            'spaceAfter' => 140,
            'line' => 300,
            'keepNext' => true,
        ]);
    }

    private function heading3(string $text): string
    {
        return $this->paragraph($text, [
            'style' => 'Heading3',
            'bold' => true,
            'color' => self::COR_DIVISORIA,
            'size' => 23,
            'align' => 'left',
            'spaceBefore' => 240,
            'spaceAfter' => 80,
            'line' => 280,
            'keepNext' => true,
        ]);
    }

    private function bodyParagraph(string $text): string
    {
        return $this->paragraph($text, [
            'size' => 24,
            'align' => 'both',
            'firstLine' => 709,
            'spaceBefore' => 0,
            'spaceAfter' => 120,
            'line' => 360,
        ]);
    }

    private function notaPadrao(string $text): string
    {
        return $this->paragraph($text, [
            'italic' => true,
            'color' => '444444',
            'size' => 20,
            'align' => 'left',
            'spaceBefore' => 40,
            'spaceAfter' => 140,
            'line' => 260,
        ]);
    }

    private function legenda(string $text): string
    {
        return $this->paragraph($text, [
            'bold' => true,
            'size' => 20,
            'align' => 'left',
            'spaceBefore' => 160,
            'spaceAfter' => 70,
            'line' => 240,
            'keepNext' => true,
        ]);
    }

    private function fonte(string $text): string
    {
        return $this->paragraph($text, [
            'color' => '333333',
            'size' => 19,
            'align' => 'left',
            'spaceBefore' => 60,
            'spaceAfter' => 180,
            'line' => 240,
        ]);
    }

    private function cellParagraph(string $text, array $opts = []): string
    {
        return $this->paragraph($text, array_merge([
            'size' => 19,
            'align' => 'left',
            'spaceBefore' => 20,
            'spaceAfter' => 20,
            'line' => 230,
        ], $opts));
    }

    private function cellHyperlinkParagraph(string $text, string $anchor): string
    {
        $anchorEsc = $this->esc($anchor);
        $textEsc = $this->esc($text);

        return '<w:p>'
            . '<w:pPr><w:spacing w:before="20" w:after="20" w:line="230" w:lineRule="auto"/><w:jc w:val="center"/></w:pPr>'
            . "<w:hyperlink w:anchor=\"{$anchorEsc}\" w:history=\"1\">"
            . '<w:r><w:rPr><w:b/><w:color w:val="0F2B4C"/><w:u w:val="single"/><w:sz w:val="19"/><w:szCs w:val="19"/></w:rPr>'
            . "<w:t xml:space=\"preserve\">{$textEsc}</w:t></w:r>"
            . '</w:hyperlink>'
            . '</w:p>';
    }

    private function krAnchorSlug(string $codigo): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($codigo))), '_');

        return $slug !== '' ? 'kr_' . $slug : '';
    }

    /**
     * @return array<string, true>
     */
    private function coletarAncorasKrDisponiveis(array $unidades): array
    {
        $mapa = [];
        foreach ($unidades as $u) {
            foreach ($u['planos'] ?? [] as $p) {
                foreach ($p['acoes'] ?? [] as $a) {
                    $slug = $this->krAnchorSlug((string) ($a['kr_codigo'] ?? ''));
                    if ($slug !== '') {
                        $mapa[$slug] = true;
                    }
                }
            }
        }

        return $mapa;
    }

    private function paragraph(string $text, array $opts = []): string
    {
        $pPr = '';
        if (!empty($opts['style'])) {
            $pPr .= '<w:pStyle w:val="' . $this->esc((string) $opts['style']) . '"/>';
        }
        if (!empty($opts['keepNext'])) {
            $pPr .= '<w:keepNext/>';
        }
        if (!empty($opts['pBdrXml'])) {
            $pPr .= $opts['pBdrXml'];
        }
        $before = (int) ($opts['spaceBefore'] ?? 0);
        $after = (int) ($opts['spaceAfter'] ?? 80);
        $line = (int) ($opts['line'] ?? 280);
        $pPr .= "<w:spacing w:before=\"{$before}\" w:after=\"{$after}\" w:line=\"{$line}\" w:lineRule=\"auto\"/>";

        $indAttrs = '';
        if (!empty($opts['leftIndent'])) {
            $indAttrs .= ' w:left="' . (int) $opts['leftIndent'] . '"';
        }
        if (!empty($opts['hanging'])) {
            $indAttrs .= ' w:hanging="' . (int) $opts['hanging'] . '"';
        } elseif (!empty($opts['firstLine'])) {
            $indAttrs .= ' w:firstLine="' . (int) $opts['firstLine'] . '"';
        }
        if ($indAttrs !== '') {
            $pPr .= "<w:ind{$indAttrs}/>";
        }
        if (!empty($opts['align'])) {
            $pPr .= '<w:jc w:val="' . $this->esc((string) $opts['align']) . '"/>';
        }

        $rPr = '';
        if (!empty($opts['bold'])) $rPr .= '<w:b/>';
        if (!empty($opts['italic'])) $rPr .= '<w:i/>';
        if (!empty($opts['color'])) $rPr .= '<w:color w:val="' . $this->esc((string) $opts['color']) . '"/>';
        if (!empty($opts['letterSpacing'])) $rPr .= '<w:spacing w:val="' . (int) $opts['letterSpacing'] . '"/>';
        if (!empty($opts['size'])) {
            $sz = (int) $opts['size'];
            $rPr .= "<w:sz w:val=\"{$sz}\"/><w:szCs w:val=\"{$sz}\"/>";
        }

        $runsXml = $this->buildMultilineRuns($text, $rPr);
        if (!empty($opts['bookmark']['name'])) {
            $bmId = (int) ($opts['bookmark']['id'] ?? 1);
            $bmName = $this->esc((string) $opts['bookmark']['name']);
            $runsXml = "<w:bookmarkStart w:id=\"{$bmId}\" w:name=\"{$bmName}\"/>{$runsXml}<w:bookmarkEnd w:id=\"{$bmId}\"/>";
        }
        return '<w:p>' . ($pPr !== '' ? "<w:pPr>{$pPr}</w:pPr>" : '') . $runsXml . '</w:p>';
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
            $pKey = $this->paragraph((string) $row[0], ['bold' => true, 'size' => $sz, 'align' => 'left', 'spaceBefore' => 20, 'spaceAfter' => 20, 'line' => 230]);
            $pVal = $this->paragraph((string) $row[1], ['size' => $sz, 'align' => 'left', 'spaceBefore' => 20, 'spaceAfter' => 20, 'line' => 230]);
            $trs .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>'
                . $this->richTableCell($pKey, $widths[0], 'EFEFEF')
                . $this->richTableCell($pVal, $widths[1], null)
                . '</w:tr>';
        }
        return $this->wrapTable($trs, $widths, true, $compact);
    }

    private function richDataTable(
        array $headers,
        array $richRows,
        array $widths,
        bool $quadroFechado = false,
        bool $cantSplitRows = true
    ): string {
        $hdrBg = $quadroFechado ? 'EFEFEF' : 'FFFFFF';
        $hdrBottomBorder = !$quadroFechado;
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

    private function richTableCell(
        string $contentXml,
        int $width,
        ?string $shading,
        bool $darkBottomBorder = false,
        string $vAlign = 'center'
    ): string {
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
            . '<w:style w:type="paragraph" w:styleId="Heading3"><w:name w:val="heading 3"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:outlineLvl w:val="2"/></w:pPr><w:rPr><w:b/><w:color w:val="0F2B4C"/><w:sz w:val="23"/><w:szCs w:val="23"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="TOC1"><w:name w:val="toc 1"/><w:basedOn w:val="Normal"/><w:pPr><w:tabs><w:tab w:val="right" w:leader="dot" w:pos="' . $larg . '"/></w:tabs><w:spacing w:before="110" w:after="40" w:line="280" w:lineRule="auto"/></w:pPr><w:rPr><w:b/><w:color w:val="111111"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="TOC2"><w:name w:val="toc 2"/><w:basedOn w:val="Normal"/><w:pPr><w:tabs><w:tab w:val="right" w:leader="dot" w:pos="' . $larg . '"/></w:tabs><w:spacing w:before="30" w:after="40" w:line="280" w:lineRule="auto"/><w:ind w:left="450"/></w:pPr><w:rPr><w:color w:val="111111"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:style>'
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

    private function plural(int $quantidade, string $singular, string $plural): string
    {
        return "{$quantidade} " . ($quantidade === 1 ? $singular : $plural);
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }
}
