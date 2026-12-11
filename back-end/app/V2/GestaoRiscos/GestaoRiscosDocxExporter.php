<?php

declare(strict_types=1);

namespace App\V2\GestaoRiscos;

use RuntimeException;
use ZipArchive;

/**
 * Gera os arquivos DOCX (OOXML padrão Word) de Gestão de Riscos e Plano de Contingências
 * no padrão editorial ABNT idêntico ao Documento Final do Planejamento Estratégico:
 * - Capa (página 0 oculta, sem página par em branco), Folha de Rosto/Ficha Técnica e Sumário com pontilhado líder + campo TOC
 * - Divisórias full-bleed (#0F2B4C) em página única garantida (header_vazio 1pt + alturas exatas com folga >= 900 dxa)
 * - Corpo ABNT (Arial 12pt, margens 3cm/2cm, numeração superior direita, tabelas IBGE, quadros fechados e matrizes heatmap)
 */
class GestaoRiscosDocxExporter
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

    public function exportToTempFile(array $painel, string $tipoDocumento = 'PLANO_RISCOS'): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'petrvs_riscos_abnt_');
        if ($tempPath === false) {
            throw new RuntimeException('Não foi possível criar arquivo temporário para o DOCX de riscos.');
        }

        $docxPath = $tempPath . '.docx';
        @unlink($tempPath);

        $zip = new ZipArchive();
        if ($zip->open($docxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível inicializar pacote OOXML (.docx).');
        }

        $layout = $this->resolverLayout($painel['opcoes_documento'] ?? []);

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('word/_rels/document.xml.rels', $this->buildDocumentRelsXml());
        $zip->addFromString('word/styles.xml', $this->buildStylesXml($layout));
        $zip->addFromString('word/settings.xml', $this->buildSettingsXml());
        $zip->addFromString('word/header_abnt.xml', $this->buildHeaderAbntXml());
        $zip->addFromString('word/header_vazio.xml', $this->buildHeaderVazioXml());
        $zip->addFromString('word/document.xml', $this->buildDocumentXml($painel, $tipoDocumento, $layout));

        $zip->close();

        return $docxPath;
    }

    private function buildDocumentXml(array $painel, string $tipoDocumento, array $layout): string
    {
        $escopo = $painel['escopo_documento'] ?? [];
        $entidadeNome = (string) ($escopo['entidade_nome'] ?? 'Instituição');
        $entidadeSigla = (string) ($escopo['entidade_sigla'] ?? '');
        $orgaoUpper = mb_strtoupper($entidadeNome, 'UTF-8');
        $orgaoComSigla = $orgaoUpper . ($entidadeSigla !== '' ? " ({$entidadeSigla})" : '');
        $localUpper = mb_strtoupper((string) ($escopo['local_emissao'] ?? 'BRASIL'), 'UTF-8');
        $anoEmissao = (string) ($escopo['ano_emissao'] ?? date('Y'));
        $fonteRodape = 'Fonte: ' . ($entidadeSigla ?: $entidadeNome) . " / SIGMA ({$anoEmissao}).";

        $unidade = $escopo['unidade'] ?? null;
        $pl = $escopo['planejamento'] ?? null;
        if ($tipoDocumento === 'PLANO_CONTINGENCIAS') {
            $tituloDocumento = $unidade
                ? "Plano de Contingências — {$unidade['sigla']}"
                : 'Plano Institucional de Contingências';
        } else {
            $tituloDocumento = $unidade
                ? "Plano de Gestão de Riscos — {$unidade['sigla']}"
                : 'Plano de Gestão de Riscos Institucionais';
        }
        $subtitulo = $pl
            ? "{$pl['nome']} ({$pl['periodo']})"
            : (string) ($escopo['abrangencia_label'] ?? 'Escopo Institucional');

        $capitulos = GestaoRiscosPdfExporter::estruturaCapitulos($tipoDocumento);

        $body = '';
        $body .= $this->buildCapaSection($tituloDocumento, $subtitulo, $unidade, $orgaoComSigla, $localUpper, $anoEmissao, $layout);
        $body .= $this->buildFolhaRostoSection($painel, $tipoDocumento, $tituloDocumento, $subtitulo, $orgaoComSigla, $localUpper, $anoEmissao, $layout);
        $body .= $this->buildSumarioSection($capitulos, $layout);

        $quadroNum = 0;
        $tabelaNum = 0;

        if ($tipoDocumento === 'PLANO_CONTINGENCIAS') {
            $body .= $this->buildCapitulosContingencias($painel, $capitulos, $tituloDocumento, $subtitulo, $orgaoComSigla, $fonteRodape, $layout, $quadroNum, $tabelaNum);
        } else {
            $body .= $this->buildCapitulosPlanoRiscos($painel, $capitulos, $tituloDocumento, $subtitulo, $orgaoComSigla, $fonteRodape, $layout, $quadroNum, $tabelaNum);
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="' . self::NS_W . '" xmlns:r="' . self::NS_R . '">'
            . '<w:body>'
            . $body
            . $this->sectPrAbntNumerado($layout)
            . '</w:body></w:document>';
    }

    private function buildCapitulosPlanoRiscos(
        array $painel,
        array $capitulos,
        string $tituloDoc,
        string $subtitulo,
        string $orgaoComSigla,
        string $fonteRodape,
        array $layout,
        int &$quadroNum,
        int &$tabelaNum
    ): string {
        $larg = $layout['larguraUtil'];
        $resumo = $painel['resumo'];
        $governanca = $painel['governanca_unidades'] ?? [];
        $matriz = $painel['matriz'] ?? ['colunas' => [], 'linhas' => []];
        $matrizPI = $painel['matriz_probabilidade_impacto'] ?? ['colunas' => [], 'linhas' => []];
        $cronograma = $painel['cronograma_tratamento'] ?? ['acoes_tratamento' => [], 'agenda_revisoes' => []];
        $riscos = $painel['riscos'] ?? [];
        $catalogos = GestaoRiscosCatalogos::catalogosParaFrontEnd();

        $mitigacaoGlobal = $resumo['indice_mitigacao_medio'] !== null
            ? number_format((float) $resumo['indice_mitigacao_medio'], 1, ',', '.') . '%'
            : 'Sem ações vinculadas';

        $xml = '';

        // CAPÍTULO 01
        $xml .= $this->buildDivisoriaCapituloSection($tituloDoc, $subtitulo, $capitulos[0], $orgaoComSigla, $layout);
        $xml .= $this->heading2('1.1 Panorama Consolidado da Carteira de Riscos', true);
        $xml .= $this->bodyParagraph('Este capítulo apresenta o panorama executivo da carteira de riscos institucionais abrangida pelo escopo selecionado, consolidando os indicadores quantitativos de criticidade, prontidão contingencial, alinhamento estratégico aos resultados-chave (KRs) e grau médio de mitigação aferido nas ações vinculadas.');

        $tabelaNum++;
        $xml .= $this->legenda("Tabela {$tabelaNum} – Indicadores consolidados da carteira de riscos institucionais");
        $wInd = $this->scaleWidths([5900, 3171], $larg);
        $indRows = [
            [$this->cellParagraph('Riscos Mapeados no Escopo'), $this->cellParagraph((string) $resumo['total_riscos'], ['bold' => true, 'align' => 'center'])],
            [$this->cellParagraph('Riscos Classificados como Críticos ou Altos'), $this->cellParagraph((string) $resumo['criticos_altos'], ['bold' => true, 'align' => 'center'])],
            [$this->cellParagraph('Riscos com Necessidade de Atuação Máxima'), $this->cellParagraph((string) $resumo['atuacao_maxima'], ['align' => 'center'])],
            [$this->cellParagraph('Planos de Contingência em Alerta ou Acionados'), $this->cellParagraph((string) $resumo['contingencias_alerta_acionadas'], ['align' => 'center'])],
            [$this->cellParagraph('Resultados-Chave (KRs) Expostos'), $this->cellParagraph((string) $resumo['krs_expostos'], ['align' => 'center'])],
            [$this->cellParagraph('Entregas Setoriais e Projetos Estruturantes Vinculados'), $this->cellParagraph("{$resumo['entregas_vinculadas']} entregas · {$resumo['projetos_vinculados']} projetos", ['align' => 'center'])],
            [$this->cellParagraph('Índice de Mitigação Média Real'), $this->cellParagraph($mitigacaoGlobal, ['bold' => true, 'align' => 'center'])],
        ];
        $xml .= $this->richDataTable(['Indicador de Monitoramento', 'Valor Apurado'], $indRows, $wInd, false, [1]);
        $xml .= $this->fonte($fonteRodape);

        $xml .= $this->heading2('1.2 Governança e Responsabilidades por Unidade');
        if (!empty($governanca)) {
            $quadroNum++;
            $xml .= $this->legenda("Quadro {$quadroNum} – Governança e papéis das unidades na gestão de riscos");
            $wGov = $this->scaleWidths([950, 2300, 1900, 2221, 1700], $larg);
            $govRows = [];
            foreach ($governanca as $g) {
                $govRows[] = [
                    $this->cellParagraph((string) $g['sigla'], ['bold' => true, 'align' => 'center']),
                    $this->cellParagraph((string) $g['nome']),
                    $this->cellParagraph((string) $g['gestor'], ['align' => 'center']),
                    $this->cellParagraph((string) $g['papeis']),
                    $this->cellParagraph("{$g['riscos_gestora']} gest. · {$g['entregas_qtd']} ent. · {$g['contingencias_qtd']} cont.", ['align' => 'center']),
                ];
            }
            $xml .= $this->richDataTable(['Sigla', 'Unidade Organizacional', 'Gestor Titular', 'Papéis na Gestão de Riscos', 'Carteira Vinculada'], $govRows, $wGov, true, [4]);
            $xml .= $this->fonte($fonteRodape);
        } else {
            $xml .= $this->notaPadrao('Nenhuma unidade vinculada aos riscos no escopo selecionado.');
        }
        $xml .= $this->sectionBreakParagraph($this->sectPrAbntNumerado($layout));

        // CAPÍTULO 02
        $xml .= $this->buildDivisoriaCapituloSection($tituloDoc, $subtitulo, $capitulos[1], $orgaoComSigla, $layout);
        $xml .= $this->heading2('2.1 Parâmetros de Classificação Institucional', true);
        $xml .= $this->bodyParagraph('A priorização dos riscos institucionais combina duas perspectivas complementares: a avaliação estratégica de Relevância e Necessidade de Atuação (matriz 4×4) e a avaliação clássica de Probabilidade e Impacto (matriz 5×5), assegurando rigor analítico na alocação de esforços preventivos e contingenciais.');

        $quadroNum++;
        $xml .= $this->legenda("Quadro {$quadroNum} – Escalas institucionais de Relevância e Necessidade de Atuação");
        $wPar = $this->scaleWidths([4535, 4536], $larg);
        $colRel = '';
        foreach ($catalogos['relevancias'] as $rel) {
            $colRel .= $this->cellParagraph("• {$rel['label']} (peso {$rel['peso']}): {$rel['descricao']}", ['size' => 18]);
        }
        $colAtu = '';
        foreach ($catalogos['atuacoes'] as $at) {
            $colAtu .= $this->cellParagraph("• {$at['label']} (peso {$at['peso']}): {$at['descricao']}", ['size' => 18]);
        }
        $xml .= $this->richDataTable(['Relevância (Afetação à Missão)', 'Necessidade de Atuação (Urgência)'], [[$colRel, $colAtu]], $wPar, true);
        $xml .= $this->fonte($fonteRodape);

        $quadroNum++;
        $xml .= $this->legenda("Quadro {$quadroNum} – Escalas técnicas de Probabilidade e Impacto (1 a 5)");
        $colProb = '';
        foreach ($catalogos['probabilidades'] as $pr) {
            $colProb .= $this->cellParagraph("• {$pr['value']} – {$pr['label']}: {$pr['descricao']}", ['size' => 18]);
        }
        $colImp = '';
        foreach ($catalogos['impactos'] as $im) {
            $colImp .= $this->cellParagraph("• {$im['value']} – {$im['label']}: {$im['descricao']}", ['size' => 18]);
        }
        $xml .= $this->richDataTable(['Probabilidade (Chance de Ocorrência)', 'Impacto (Severidade Institucional)'], [[$colProb, $colImp]], $wPar, true);
        $xml .= $this->fonte($fonteRodape);

        $xml .= $this->heading2('2.2 Matriz de Priorização (Relevância × Atuação)');
        $quadroNum++;
        $xml .= $this->legenda("Quadro {$quadroNum} – Distribuição de riscos na Matriz de Priorização (Relevância × Atuação)");
        $xml .= $this->buildMatrizRelevanciaAtuacaoTable($matriz, $larg);
        $xml .= $this->fonte("{$fonteRodape} Nota: tonalidade varia conforme a classificação e a concentração de riscos na célula.");

        $xml .= $this->heading2('2.3 Matriz de Risco (Probabilidade × Impacto)');
        $quadroNum++;
        $xml .= $this->legenda("Quadro {$quadroNum} – Distribuição de riscos na Matriz de Risco (Probabilidade × Impacto 5×5)");
        $xml .= $this->buildMatrizProbabilidadeImpactoTable($matrizPI, $larg);
        $xml .= $this->fonte("{$fonteRodape} Nota: score P×I (Baixo: 1–4 · Médio: 5–9 · Alto: 10–15 · Crítico: 16–25).");
        $xml .= $this->sectionBreakParagraph($this->sectPrAbntNumerado($layout));

        // CAPÍTULO 03
        $xml .= $this->buildDivisoriaCapituloSection($tituloDoc, $subtitulo, $capitulos[2], $orgaoComSigla, $layout);
        $xml .= $this->heading2('3.1 Exposição Estratégica por Eixo Temático', true);
        if (!empty($painel['exposicao_por_eixo'])) {
            $tabelaNum++;
            $xml .= $this->legenda("Tabela {$tabelaNum} – Exposição dos eixos temáticos estratégicos aos riscos mapeados");
            $wEixo = $this->scaleWidths([3871, 900, 1200, 1000, 1000, 1100], $larg);
            $eixoRows = [];
            foreach ($painel['exposicao_por_eixo'] as $ex) {
                $mit = $ex['mitigacao_media_pct'] !== null
                    ? number_format((float) $ex['mitigacao_media_pct'], 1, ',', '.') . '%'
                    : '—';
                $eixoRows[] = [
                    $this->cellParagraph((string) $ex['nome'], ['bold' => true]),
                    $this->cellParagraph((string) $ex['total_riscos'], ['align' => 'center']),
                    $this->cellParagraph((string) $ex['criticos_altos'], ['align' => 'center']),
                    $this->cellParagraph((string) $ex['krs_expostos'], ['align' => 'center']),
                    $this->cellParagraph((string) $ex['entregas_vinculadas'], ['align' => 'center']),
                    $this->cellParagraph($mit, ['align' => 'center']),
                ];
            }
            $xml .= $this->richDataTable(['Eixo Temático', 'Riscos', 'Crít./Altos', 'KRs', 'Ações', 'Mitigação'], $eixoRows, $wEixo, false, [1, 2, 3, 4, 5]);
            $xml .= $this->fonte($fonteRodape);
        } else {
            $xml .= $this->notaPadrao('Nenhum eixo temático estratégico vinculado diretamente aos riscos do escopo selecionado.');
        }

        $xml .= $this->heading2('3.2 Inventário Consolidado de Riscos');
        if (!empty($riscos)) {
            $tabelaNum++;
            $xml .= $this->legenda("Tabela {$tabelaNum} – Inventário consolidado dos riscos institucionais no escopo");
            $wInv = $this->scaleWidths([650, 2650, 880, 820, 800, 840, 1300, 1131], $larg);
            $invRows = [];
            foreach ($riscos as $r) {
                $mit = $r['indice_mitigacao_pct'] !== null
                    ? number_format((float) $r['indice_mitigacao_pct'], 1, ',', '.') . '%'
                    : '—';
                $scorePI = (int) $r['probabilidade'] * (int) $r['impacto'];
                $qtdAcoes = (int) (($r['contadores']['entregas'] ?? 0) + ($r['contadores']['projetos'] ?? 0));
                if (!empty($r['grau_mitigacao'])) {
                    $colMit = $this->cellParagraph((string) $r['grau_mitigacao'], ['bold' => true, 'align' => 'center'])
                        . $this->cellParagraph("{$qtdAcoes} ação(ões) · {$mit}", ['align' => 'center', 'size' => 17, 'color' => '444444']);
                } else {
                    $colMit = $this->cellParagraph($mit, ['align' => 'center']);
                }
                $invRows[] = [
                    $this->cellParagraph((string) $r['codigo'], ['bold' => true, 'align' => 'center']),
                    $this->cellParagraph((string) $r['titulo']),
                    $this->cellParagraph((string) $r['relevancia_label'], ['align' => 'center']),
                    $this->cellParagraph((string) $r['atuacao_label'], ['align' => 'center']),
                    $this->cellParagraph("{$r['probabilidade']}×{$r['impacto']} ({$scorePI})", ['align' => 'center']),
                    $this->cellParagraph((string) $r['nivel_inerente_label'], ['bold' => true, 'align' => 'center']),
                    $colMit,
                    $this->cellParagraph((string) ($r['responsaveis_siglas'] ?: '—'), ['align' => 'center']),
                ];
            }
            $xml .= $this->richDataTable(['Cód.', 'Evento de Risco', 'Relevância', 'Atuação', 'P × I', 'Inerente', 'Mitigação', 'Responsáveis'], $invRows, $wInv, false, [6]);
            $xml .= $this->fonte($fonteRodape);
        } else {
            $xml .= $this->notaPadrao('Nenhum risco institucional cadastrado para os filtros selecionados.');
        }
        $xml .= $this->sectionBreakParagraph($this->sectPrAbntNumerado($layout));

        // CAPÍTULO 04
        $xml .= $this->buildDivisoriaCapituloSection($tituloDoc, $subtitulo, $capitulos[3], $orgaoComSigla, $layout);
        $xml .= $this->heading2('4.1 Ações de Tratamento e Mitigação', true);
        if (!empty($cronograma['acoes_tratamento'])) {
            $quadroNum++;
            $xml .= $this->legenda("Quadro {$quadroNum} – Ações de tratamento, entregas setoriais, projetos e providências sugeridas");
            $wAc = $this->scaleWidths([700, 1380, 3391, 1050, 1050, 1500], $larg);
            $acRows = [];
            foreach ($cronograma['acoes_tratamento'] as $ac) {
                $sit = $ac['progresso'] !== '-' ? "{$ac['progresso']} · {$ac['situacao']}" : (string) $ac['situacao'];
                $acRows[] = [
                    $this->cellParagraph((string) $ac['risco_codigo'], ['bold' => true, 'align' => 'center']),
                    $this->cellParagraph((string) $ac['tipo'], ['align' => 'center']),
                    $this->cellParagraph((string) $ac['titulo']),
                    $this->cellParagraph((string) $ac['responsavel'], ['align' => 'center']),
                    $this->cellParagraph((string) $ac['prazo'], ['align' => 'center']),
                    $this->cellParagraph($sit, ['align' => 'center']),
                ];
            }
            $xml .= $this->richDataTable(['Risco', 'Instrumento', 'Ação de Tratamento / Mitigação', 'Unidade', 'Prazo', 'Situação Real'], $acRows, $wAc, true, [5]);
            $xml .= $this->fonte($fonteRodape);
        } else {
            $xml .= $this->notaPadrao('Nenhuma entrega setorial, projeto estruturante ou providência de tratamento vinculada ao escopo.');
        }

        $xml .= $this->heading2('4.2 Agenda de Revisões Periódicas');
        if (!empty($cronograma['agenda_revisoes'])) {
            $tabelaNum++;
            $xml .= $this->legenda("Tabela {$tabelaNum} – Agenda de revisões periódicas da carteira de riscos");
            $wRev = $this->scaleWidths([750, 3521, 1150, 1000, 1250, 1400], $larg);
            $revRows = [];
            foreach ($cronograma['agenda_revisoes'] as $rev) {
                $revRows[] = [
                    $this->cellParagraph((string) $rev['risco_codigo'], ['bold' => true, 'align' => 'center']),
                    $this->cellParagraph((string) $rev['risco_titulo']),
                    $this->cellParagraph((string) $rev['unidade'], ['align' => 'center']),
                    $this->cellParagraph((string) $rev['nivel_inerente'], ['align' => 'center']),
                    $this->cellParagraph((string) $rev['proxima_revisao'], ['align' => 'center']),
                    $this->cellParagraph((string) $rev['situacao'], ['align' => 'center']),
                ];
            }
            $xml .= $this->richDataTable(['Risco', 'Evento de Risco', 'Unidade', 'Nível', 'Próx. Revisão', 'Situação'], $revRows, $wRev, false);
            $xml .= $this->fonte($fonteRodape);
        } else {
            $xml .= $this->notaPadrao('Nenhuma revisão periódica pendente ou agendada no escopo.');
        }
        $xml .= $this->sectionBreakParagraph($this->sectPrAbntNumerado($layout));

        // CAPÍTULO 05
        $xml .= $this->buildDivisoriaCapituloSection($tituloDoc, $subtitulo, $capitulos[4], $orgaoComSigla, $layout);
        $xml .= $this->heading2('5.1 Detalhamento Analítico dos Riscos Institucionais', true);
        if (!empty($riscos)) {
            foreach ($riscos as $r) {
                $xml .= $this->heading3("{$r['codigo']} – {$r['titulo']}");
                $xml .= $this->labeledParagraph('Descrição do evento:', (string) $r['descricao_evento']);

                $scorePI = (int) $r['probabilidade'] * (int) $r['impacto'];
                $grauTxt = !empty($r['grau_mitigacao']) ? "Grau: {$r['grau_mitigacao']} | " : '';
                $mitTxt = $r['indice_mitigacao_pct'] !== null
                    ? ' · Execução ' . number_format((float) $r['indice_mitigacao_pct'], 1, ',', '.') . '%'
                    : '';
                $fichaRiscoRows = [
                    ['Classificação (4×4 e 5×5)', "Relevância: {$r['relevancia_label']} | Atuação: {$r['atuacao_label']} | P{$r['probabilidade']}×I{$r['impacto']} (Score {$scorePI})"],
                    ['Criticidade e Mitigação', "Inerente: {$r['nivel_inerente_label']} | Residual: {$r['nivel_residual_label']} | {$grauTxt}Status: {$r['status_label']}{$mitTxt}"],
                ];
                if (!empty($r['responsaveis_siglas'])) {
                    $fichaRiscoRows[] = ['Responsáveis', (string) $r['responsaveis_siglas']];
                }
                if (!empty($r['alertas_dinamicos']['possui_alerta_gatilho'])) {
                    $ad = $r['alertas_dinamicos'];
                    $fichaRiscoRows[] = ['Alertas Dinâmicos Ativos', "{$ad['qtd_entregas_atrasadas']} entrega(s) vencida(s) · {$ad['qtd_repactuacoes_pendentes']} repactuação(ões) pendente(s)"];
                }
                $wF = [(int) round($larg * 0.28), $larg - (int) round($larg * 0.28)];
                $xml .= $this->keyValueTable($fichaRiscoRows, $wF, true);

                if (!empty($r['objetivos'])) {
                    $xml .= $this->subSectionLabel('Objetivos e KRs Estratégicos Vinculados');
                    foreach ($r['objetivos'] as $ob) {
                        $eixo = !empty($ob['eixo_nome']) ? " ({$ob['eixo_nome']})" : '';
                        $xml .= $this->bullet("{$ob['tipo_vinculo_label']}: {$ob['nome']}{$eixo}");
                    }
                }
                if (!empty($r['entregas'])) {
                    $xml .= $this->subSectionLabel('Ações Setoriais Vinculadas (Planos de Ação)');
                    foreach ($r['entregas'] as $en) {
                        $prog = number_format((float) $en['progresso_realizado'], 1, ',', '.');
                        $atraso = !empty($en['atrasada']) ? ' [Em atraso]' : '';
                        $xml .= $this->bullet("[{$en['unidade_sigla']}] {$en['descricao']} — {$en['papel_label']} (Progresso: {$prog}%){$atraso}");
                    }
                }
                if (!empty($r['projetos'])) {
                    $xml .= $this->subSectionLabel('Projetos Estruturantes Vinculados');
                    foreach ($r['projetos'] as $pr) {
                        $prog = number_format((float) $pr['progresso'], 1, ',', '.');
                        $xml .= $this->bullet("{$pr['nome']} ({$pr['papel_label']}) — Progresso: {$prog}%");
                    }
                }
                if (!empty($r['fatores'])) {
                    $xml .= $this->subSectionLabel('Fatores / Causas');
                    foreach ($r['fatores'] as $f) {
                        $txt = "{$f['tipo_label']} – {$f['titulo']}" . ($f['descricao'] ? ": {$f['descricao']}" : '');
                        $xml .= $this->bullet($txt);
                    }
                }
                if (!empty($r['consequencias'])) {
                    $xml .= $this->subSectionLabel('Consequências Potenciais');
                    foreach ($r['consequencias'] as $c) {
                        $txt = "{$c['dimensao_label']} ({$c['severidade']}) – {$c['titulo']}" . ($c['descricao'] ? ": {$c['descricao']}" : '');
                        $xml .= $this->bullet($txt);
                    }
                }
                if (!empty($r['medidas_adotadas'])) {
                    $xml .= $this->subSectionLabel('Medidas Adotadas / Em Andamento');
                    foreach ($r['medidas_adotadas'] as $m) {
                        $mf = GestaoRiscosPdfExporter::formatarMedidaTexto($m);
                        $pref = $mf['categoria'] !== '' ? "{$mf['categoria']}: " : '';
                        $desc = $mf['descricao'] !== '' ? " — {$mf['descricao']}" : '';
                        $xml .= $this->bullet("{$pref}{$mf['titulo']}{$desc}");
                    }
                }
                if (!empty($r['providencias_sugeridas'])) {
                    $xml .= $this->subSectionLabel('Providências Sugeridas (O que pode ser feito)');
                    foreach ($r['providencias_sugeridas'] as $p) {
                        $pf = GestaoRiscosPdfExporter::formatarMedidaTexto($p);
                        $pref = $pf['categoria'] !== '' ? "{$pf['categoria']}: " : '';
                        $desc = $pf['descricao'] !== '' ? " — {$pf['descricao']}" : '';
                        $xml .= $this->bullet("{$pref}{$pf['titulo']}{$desc}");
                    }
                }
                if (!empty($r['contingencias'])) {
                    $xml .= $this->subSectionLabel('Planos de Contingência');
                    foreach ($r['contingencias'] as $cg) {
                        $un = $cg['unidade_sigla'] ? " ({$cg['unidade_sigla']})" : '';
                        $xml .= $this->bullet("{$cg['titulo']} [{$cg['status_label']}] — Gatilho: {$cg['gatilho']} | Ação: {$cg['acao_contingencial']}{$un}");
                    }
                }
            }
        } else {
            $xml .= $this->notaPadrao('Nenhum risco institucional cadastrado para os filtros selecionados.');
        }

        return $xml;
    }

    private function buildCapitulosContingencias(
        array $painel,
        array $capitulos,
        string $tituloDoc,
        string $subtitulo,
        string $orgaoComSigla,
        string $fonteRodape,
        array $layout,
        int &$quadroNum,
        int &$tabelaNum
    ): string {
        $larg = $layout['larguraUtil'];
        $pc = $painel['plano_contingencias'] ?? [
            'resumo' => ['total_contingencias' => 0, 'riscos_cobertos' => 0, 'riscos_sem_contingencia' => 0, 'prontas' => 0, 'em_alerta' => 0, 'acionadas' => 0, 'executadas' => 0, 'incidentes_registrados' => 0, 'desvios_entrega_ativos' => 0],
            'matriz_acionamento' => [],
            'riscos_sem_contingencia' => [],
            'historico_incidentes' => [],
        ];
        $resPc = $pc['resumo'];
        $matrizPI = $painel['matriz_probabilidade_impacto'] ?? ['colunas' => [], 'linhas' => []];

        $xml = '';

        // CAPÍTULO 01
        $xml .= $this->buildDivisoriaCapituloSection($tituloDoc, $subtitulo, $capitulos[0], $orgaoComSigla, $layout);
        $xml .= $this->heading2('1.1 Síntese da Capacidade de Resposta e Prontidão', true);
        $xml .= $this->bodyParagraph('Este capítulo sintetiza o estado de prontidão institucional diante da materialização potencial dos riscos mapeados, apresentando o quantitativo de planos de contingência estruturados, a cobertura da carteira ativa, os desvios operacionais monitorados e a distribuição de criticidade na matriz Probabilidade × Impacto.');

        $tabelaNum++;
        $xml .= $this->legenda("Tabela {$tabelaNum} – Indicadores de prontidão e cobertura contingencial");
        $wInd = $this->scaleWidths([5900, 3171], $larg);
        $indRows = [
            [$this->cellParagraph('Planos de Contingência Mapeados'), $this->cellParagraph((string) $resPc['total_contingencias'], ['bold' => true, 'align' => 'center'])],
            [$this->cellParagraph('Contingências Prontas / Em Alerta'), $this->cellParagraph("{$resPc['prontas']} / {$resPc['em_alerta']}", ['align' => 'center'])],
            [$this->cellParagraph('Contingências Acionadas / Executadas'), $this->cellParagraph("{$resPc['acionadas']} / {$resPc['executadas']}", ['align' => 'center'])],
            [$this->cellParagraph('Riscos Cobertos por Plano B'), $this->cellParagraph((string) $resPc['riscos_cobertos'], ['bold' => true, 'align' => 'center'])],
            [$this->cellParagraph('Riscos Ativos sem Contingência Definida (Lacunas)'), $this->cellParagraph((string) $resPc['riscos_sem_contingencia'], ['bold' => true, 'align' => 'center'])],
            [$this->cellParagraph('Incidentes Registrados / Desvios de Entrega Ativos'), $this->cellParagraph("{$resPc['incidentes_registrados']} / {$resPc['desvios_entrega_ativos']}", ['align' => 'center'])],
        ];
        $xml .= $this->richDataTable(['Indicador de Prontidão', 'Valor Apurado'], $indRows, $wInd, false, [1]);
        $xml .= $this->fonte($fonteRodape);

        $xml .= $this->heading2('1.2 Distribuição de Criticidade (Matriz Probabilidade × Impacto)');
        $quadroNum++;
        $xml .= $this->legenda("Quadro {$quadroNum} – Mapa de calor dos riscos no escopo (Probabilidade × Impacto 5×5)");
        $xml .= $this->buildMatrizProbabilidadeImpactoTable($matrizPI, $larg);
        $xml .= $this->fonte("{$fonteRodape} Nota: tonalidade varia conforme a classificação e a concentração de riscos na célula.");
        $xml .= $this->sectionBreakParagraph($this->sectPrAbntNumerado($layout));

        // CAPÍTULO 02
        $xml .= $this->buildDivisoriaCapituloSection($tituloDoc, $subtitulo, $capitulos[1], $orgaoComSigla, $layout);
        $xml .= $this->heading2('2.1 Protocolos, Gatilhos Objetivos e Planos B', true);
        if (!empty($pc['matriz_acionamento'])) {
            $quadroNum++;
            $xml .= $this->legenda("Quadro {$quadroNum} – Matriz operacional de acionamento rápido de contingências");
            $wAc = $this->scaleWidths([1650, 2050, 2471, 1450, 1450], $larg);
            $rows = [];
            foreach ($pc['matriz_acionamento'] as $item) {
                $statusTxt = (string) $item['status_label'];
                if (!empty($item['acionado_em'])) {
                    $statusTxt .= "\nEm {$item['acionado_em']}";
                }
                if (!empty($item['desvios_entrega'])) {
                    $statusTxt .= "\nDesvios: " . implode('; ', $item['desvios_entrega']);
                }
                $rows[] = [
                    $this->cellParagraph("{$item['risco_codigo']} ({$item['risco_nivel']})", ['bold' => true])
                        . $this->cellParagraph((string) $item['risco_titulo'])
                        . $this->cellParagraph("Plano: {$item['contingencia_titulo']}", ['size' => 17, 'color' => '444444']),
                    $this->cellParagraph((string) $item['gatilho']),
                    $this->cellParagraph((string) $item['acao_contingencial']),
                    $this->cellParagraph((string) $item['unidade_sigla'], ['bold' => true])
                        . $this->cellParagraph("Gestor: {$item['gestor_executor']}", ['size' => 17, 'color' => '444444']),
                    $this->cellParagraph($statusTxt),
                ];
            }
            $xml .= $this->richDataTable(['Risco / Contingência', 'Gatilho Objetivo', 'Ação Contingencial (Plano B)', 'Executor & Gestor', 'Status / Desvios'], $rows, $wAc, true);
            $xml .= $this->fonte($fonteRodape);
        } else {
            $xml .= $this->notaPadrao('Nenhum plano de contingência cadastrado para os riscos do escopo selecionado.');
        }
        $xml .= $this->sectionBreakParagraph($this->sectPrAbntNumerado($layout));

        // CAPÍTULO 03
        $xml .= $this->buildDivisoriaCapituloSection($tituloDoc, $subtitulo, $capitulos[2], $orgaoComSigla, $layout);
        $xml .= $this->heading2('3.1 Lacunas de Cobertura (Riscos Ativos sem Plano B)', true);
        if (!empty($pc['riscos_sem_contingencia'])) {
            $tabelaNum++;
            $xml .= $this->legenda("Tabela {$tabelaNum} – Riscos institucionais ativos sem plano de contingência definido");
            $wLac = $this->scaleWidths([850, 3821, 1650, 1750, 1000], $larg);
            $lacRows = [];
            foreach ($pc['riscos_sem_contingencia'] as $lac) {
                $lacRows[] = [
                    $this->cellParagraph((string) $lac['codigo'], ['bold' => true, 'align' => 'center']),
                    $this->cellParagraph((string) $lac['titulo']),
                    $this->cellParagraph("{$lac['nivel_inerente']} / {$lac['atuacao']}", ['align' => 'center']),
                    $this->cellParagraph((string) $lac['responsaveis'], ['align' => 'center']),
                    $this->cellParagraph((string) $lac['desvios_ativos'], ['align' => 'center']),
                ];
            }
            $xml .= $this->richDataTable(['Código', 'Risco Institucional', 'Nível / Atuação', 'Responsáveis', 'Desvios'], $lacRows, $wLac, false, [4]);
            $xml .= $this->fonte($fonteRodape);
        } else {
            $xml .= $this->notaPadrao('Todos os riscos ativos do escopo possuem plano de contingência definido.');
        }

        $xml .= $this->heading2('3.2 Registro de Incidentes, Repactuações e Acionamentos');
        if (!empty($pc['historico_incidentes'])) {
            $quadroNum++;
            $xml .= $this->legenda("Quadro {$quadroNum} – Histórico de incidentes, repactuações e acionamentos contingenciais");
            $wInc = $this->scaleWidths([1050, 1200, 1100, 3421, 2300], $larg);
            $incRows = [];
            foreach ($pc['historico_incidentes'] as $inc) {
                $incRows[] = [
                    $this->cellParagraph((string) $inc['data_ocorrencia']),
                    $this->cellParagraph((string) $inc['origem']),
                    $this->cellParagraph((string) $inc['risco_codigo'], ['bold' => true]),
                    $this->cellParagraph((string) $inc['descricao']),
                    $this->cellParagraph((string) $inc['impacto_real']),
                ];
            }
            $xml .= $this->richDataTable(['Data', 'Origem', 'Risco', 'Descrição da Ocorrência', 'Impacto Observado'], $incRows, $wInc, true);
            $xml .= $this->fonte($fonteRodape);
        } else {
            $xml .= $this->notaPadrao('Nenhum incidente ou acionamento registrado no banco para os riscos deste escopo.');
        }

        return $xml;
    }

    private function buildMatrizRelevanciaAtuacaoTable(array $matriz, int $larguraUtil): string
    {
        $colCount = max(1, count($matriz['colunas'] ?? []));
        $wFirst = (int) round($larguraUtil * 0.24);
        $wCell = (int) floor(($larguraUtil - $wFirst) / $colCount);
        $widths = [$wFirst];
        $acc = $wFirst;
        for ($i = 0; $i < $colCount; $i++) {
            $w = ($i === $colCount - 1) ? ($larguraUtil - $acc) : $wCell;
            $widths[] = $w;
            $acc += $w;
        }

        $hdrCells = $this->richTableCell($this->cellParagraph('Relevância \ Atuação', ['bold' => true]), $widths[0], 'EFEFEF');
        foreach ($matriz['colunas'] ?? [] as $idx => $col) {
            $hdrCells .= $this->richTableCell($this->cellParagraph((string) $col['label'], ['bold' => true, 'align' => 'center']), $widths[$idx + 1], 'EFEFEF');
        }
        $trs = "<w:tr><w:trPr><w:cantSplit/><w:tblHeader/></w:trPr>{$hdrCells}</w:tr>";

        foreach ($matriz['linhas'] ?? [] as $linha) {
            $rowCells = $this->richTableCell($this->cellParagraph((string) $linha['relevancia_label'], ['bold' => true]), $widths[0], 'EFEFEF');
            foreach ($linha['celulas'] as $idx => $cel) {
                $cor = GestaoRiscosCatalogos::coresHeatmap((string) $cel['nivel'], (int) ($cel['intensidade'] ?? 0));
                $content = $this->cellParagraph((string) $cel['total'], ['bold' => true, 'align' => 'center', 'color' => $cor['fg'], 'size' => 22])
                    . $this->cellParagraph(mb_strtoupper((string) ($cel['nivel_label'] ?? $cel['nivel']), 'UTF-8'), ['bold' => true, 'align' => 'center', 'color' => $cor['sub'], 'size' => 15]);
                $rowCells .= $this->richTableCell($content, $widths[$idx + 1], $cor['bg'], false, 'center');
            }
            $trs .= "<w:tr><w:trPr><w:cantSplit/></w:trPr>{$rowCells}</w:tr>";
        }

        return $this->wrapTable($trs, $widths, true, false);
    }

    private function buildMatrizProbabilidadeImpactoTable(array $matrizPI, int $larguraUtil): string
    {
        $colCount = max(1, count($matrizPI['colunas'] ?? []));
        $wFirst = (int) round($larguraUtil * 0.22);
        $wCell = (int) floor(($larguraUtil - $wFirst) / $colCount);
        $widths = [$wFirst];
        $acc = $wFirst;
        for ($i = 0; $i < $colCount; $i++) {
            $w = ($i === $colCount - 1) ? ($larguraUtil - $acc) : $wCell;
            $widths[] = $w;
            $acc += $w;
        }

        $hdrCells = $this->richTableCell($this->cellParagraph('Probabilidade \ Impacto', ['bold' => true, 'size' => 18]), $widths[0], 'EFEFEF');
        foreach ($matrizPI['colunas'] ?? [] as $idx => $col) {
            $hdrCells .= $this->richTableCell($this->cellParagraph("{$col['value']} – {$col['label']}", ['bold' => true, 'align' => 'center', 'size' => 17]), $widths[$idx + 1], 'EFEFEF');
        }
        $trs = "<w:tr><w:trPr><w:cantSplit/><w:tblHeader/></w:trPr>{$hdrCells}</w:tr>";

        foreach ($matrizPI['linhas'] ?? [] as $linha) {
            $rowCells = $this->richTableCell($this->cellParagraph("{$linha['probabilidade']} – {$linha['probabilidade_label']}", ['bold' => true, 'size' => 18]), $widths[0], 'EFEFEF');
            foreach ($linha['celulas'] as $idx => $cel) {
                $cor = GestaoRiscosCatalogos::coresHeatmap((string) $cel['nivel'], (int) ($cel['intensidade'] ?? 0));
                $content = $this->cellParagraph((string) $cel['total'], ['bold' => true, 'align' => 'center', 'color' => $cor['fg'], 'size' => 22])
                    . $this->cellParagraph(mb_strtoupper((string) $cel['nivel_label'], 'UTF-8') . " · {$cel['score']}", ['bold' => true, 'align' => 'center', 'color' => $cor['sub'], 'size' => 14]);
                $rowCells .= $this->richTableCell($content, $widths[$idx + 1], $cor['bg'], false, 'center');
            }
            $trs .= "<w:tr><w:trPr><w:cantSplit/></w:trPr>{$rowCells}</w:tr>";
        }

        return $this->wrapTable($trs, $widths, true, false);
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
        array $painel,
        string $tipoDocumento,
        string $tituloDocumento,
        string $subtitulo,
        string $orgaoComSigla,
        string $localUpper,
        string $anoEmissao,
        array $layout
    ): string {
        $paisagem = $layout['paisagem'];
        $larg = $layout['larguraUtil'];
        $escopo = $painel['escopo_documento'] ?? [];
        $entidadeNome = (string) ($escopo['entidade_nome'] ?? 'Instituição');
        $entidadeSigla = (string) ($escopo['entidade_sigla'] ?? '');
        $entSiglaTxt = $entidadeSigla !== '' ? " ({$entidadeSigla})" : '';
        $unidade = $escopo['unidade'] ?? null;
        $pl = $escopo['planejamento'] ?? null;

        $pTopo = $this->paragraph($orgaoComSigla, ['bold' => true, 'size' => 24, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 0, 'line' => 276]);

        $miolo = $this->paragraph(mb_strtoupper($tituloDocumento, 'UTF-8'), ['bold' => true, 'size' => 28, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => 80, 'line' => 290]);
        $miolo .= $this->paragraph($subtitulo, ['bold' => true, 'size' => 24, 'align' => 'center', 'spaceBefore' => 0, 'spaceAfter' => $paisagem ? 200 : 420, 'line' => 276]);

        if ($tipoDocumento === 'PLANO_CONTINGENCIAS') {
            $notaNatureza = "Documento oficial consolidador do Plano Institucional de Contingências da {$entidadeNome}{$entSiglaTxt}, estruturando os protocolos de resposta rápida, gatilhos objetivos de acionamento, responsáveis executores, lacunas de cobertura contingencial e registro histórico de incidentes e desvios.";
            $tituloFicha = 'FICHA TÉCNICA DO PLANO DE CONTINGÊNCIAS';
            $resPc = $painel['plano_contingencias']['resumo'] ?? ['total_contingencias' => 0, 'prontas' => 0, 'em_alerta' => 0, 'acionadas' => 0, 'executadas' => 0, 'riscos_cobertos' => 0, 'riscos_sem_contingencia' => 0, 'incidentes_registrados' => 0];
            $fichaRows = [
                ['Abrangência Operacional', (string) ($escopo['abrangencia_label'] ?? 'Institucional')],
            ];
            if ($unidade) {
                $fichaRows[] = ['Unidade / Gestor Titular', "{$unidade['sigla']} – {$unidade['nome']} (" . ($unidade['gestor'] ?: 'Gestor não designado') . ')'];
            }
            if ($pl) {
                $fichaRows[] = ['Ciclo Referencial', "{$pl['nome']} ({$pl['periodo']})"];
            }
            $fichaRows[] = ['Prontidão Contingencial', "{$resPc['total_contingencias']} plano(s) ({$resPc['prontas']} prontas · {$resPc['em_alerta']} em alerta · {$resPc['acionadas']} acionadas · {$resPc['executadas']} executadas)"];
            $fichaRows[] = ['Cobertura de Riscos', "{$resPc['riscos_cobertos']} coberto(s) · {$resPc['riscos_sem_contingencia']} sem contingência (lacunas) · {$resPc['incidentes_registrados']} incidente(s)"];
        } else {
            $notaNatureza = "Documento oficial consolidador do Plano de Gestão de Riscos Institucionais da {$entidadeNome}{$entSiglaTxt}, reunindo governança por unidade organizacional, parâmetros metodológicos, matrizes de priorização (Relevância × Atuação e Probabilidade × Impacto), exposição estratégica, plano de tratamento e fichas analíticas Bow-Tie para o ciclo vigente.";
            $tituloFicha = 'FICHA TÉCNICA DO PLANO DE GESTÃO DE RISCOS';
            $res = $painel['resumo'];
            $mitGlobal = $res['indice_mitigacao_medio'] !== null
                ? number_format((float) $res['indice_mitigacao_medio'], 1, ',', '.') . '%'
                : 'Sem ações vinculadas';
            $fichaRows = [
                ['Abrangência', (string) ($escopo['abrangencia_label'] ?? 'Institucional')],
            ];
            if ($unidade) {
                $fichaRows[] = ['Unidade / Gestor Titular', "{$unidade['sigla']} – {$unidade['nome']} (" . ($unidade['gestor'] ?: 'Gestor não designado') . ')'];
            }
            if ($pl) {
                $fichaRows[] = ['Ciclo Referencial', "{$pl['nome']} ({$pl['periodo']})"];
            }
            if ($pl && (!empty($pl['missao']) || !empty($pl['visao']))) {
                $ref = trim(($pl['missao'] ? "Missão: {$pl['missao']}" : '') . ($pl['missao'] && $pl['visao'] ? "\n" : '') . ($pl['visao'] ? "Visão: {$pl['visao']}" : ''));
                $fichaRows[] = ['Referencial Estratégico', $ref];
            }
            $fichaRows[] = ['Carteira Consolidada', "{$res['total_riscos']} risco(s) mapeado(s) ({$res['criticos_altos']} críticos/altos · {$res['atuacao_maxima']} atuação máxima · mitigação média real: {$mitGlobal})"];
        }

        if (!empty($escopo['filtros_aplicados'])) {
            $fichaRows[] = ['Filtros Aplicados', implode(' | ', $escopo['filtros_aplicados'])];
        }
        $fichaRows[] = ['Data e Hora de Emissão', (string) $painel['gerado_em']];

        $miolo .= $this->paragraph($notaNatureza, [
            'size' => 20,
            'color' => '222222',
            'leftIndent' => (int) round($larg * 0.36),
            'align' => 'both',
            'spaceBefore' => 0,
            'spaceAfter' => $paisagem ? 200 : 420,
            'line' => 260,
        ]);
        $miolo .= $this->paragraph($tituloFicha, ['bold' => true, 'size' => 20, 'align' => 'left', 'spaceBefore' => 40, 'spaceAfter' => 80, 'line' => 240]);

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

    private function subSectionLabel(string $text): string
    {
        return $this->paragraph(mb_strtoupper($text, 'UTF-8'), [
            'bold' => true,
            'color' => self::COR_DIVISORIA,
            'size' => 18,
            'align' => 'left',
            'spaceBefore' => 110,
            'spaceAfter' => 40,
            'line' => 240,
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

    private function labeledParagraph(string $label, string $value): string
    {
        return '<w:p><w:pPr><w:spacing w:before="40" w:after="80" w:line="300" w:lineRule="auto"/><w:jc w:val="both"/></w:pPr>'
            . '<w:r><w:rPr><w:b/><w:color w:val="111111"/><w:sz w:val="21"/><w:szCs w:val="21"/></w:rPr><w:t xml:space="preserve">' . $this->esc($label . ' ') . '</w:t></w:r>'
            . '<w:r><w:rPr><w:color w:val="111111"/><w:sz w:val="21"/><w:szCs w:val="21"/></w:rPr><w:t xml:space="preserve">' . $this->esc($value) . '</w:t></w:r>'
            . '</w:p>';
    }

    private function bullet(string $text): string
    {
        return $this->paragraph('•  ' . $text, [
            'size' => 20,
            'align' => 'both',
            'leftIndent' => 560,
            'hanging' => 260,
            'spaceBefore' => 0,
            'spaceAfter' => 55,
            'line' => 280,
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
        array $numericCols = [],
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

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }
}
