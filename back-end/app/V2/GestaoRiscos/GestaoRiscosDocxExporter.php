<?php

declare(strict_types=1);

namespace App\V2\GestaoRiscos;

use RuntimeException;
use ZipArchive;

class GestaoRiscosDocxExporter
{
    private const NS_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    public function exportToTempFile(array $painel, string $tipoDocumento = 'PLANO_RISCOS'): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'petrvs_riscos_');
        if ($tempPath === false) {
            throw new RuntimeException('Não foi possível criar arquivo temporário para o DOCX de riscos.');
        }

        $docxPath = $tempPath . '.docx';
        @unlink($tempPath);

        $zip = new ZipArchive();
        if ($zip->open($docxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível inicializar pacote OOXML (.docx).');
        }

        $escopo = $painel['escopo_documento'] ?? [];
        $orgaoHeader = (string) ($escopo['cabecalho_orgao'] ?? ($escopo['entidade_nome'] ?? 'Gestão Estratégica'));
        $docBody = $tipoDocumento === 'PLANO_CONTINGENCIAS'
            ? $this->buildPlanoContingenciasBody($painel)
            : $this->buildPlanoRiscosBody($painel);

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('word/_rels/document.xml.rels', $this->buildDocumentRelsXml());
        $zip->addFromString('word/styles.xml', $this->buildStylesXml());
        $zip->addFromString('word/header1.xml', $this->buildHeaderXml($orgaoHeader, $tipoDocumento));
        $zip->addFromString('word/footer1.xml', $this->buildFooterXml($painel['gerado_em']));
        $zip->addFromString('word/document.xml', $this->wrapDocumentXml($docBody));

        $zip->close();

        return $docxPath;
    }

    private function buildPlanoRiscosBody(array $painel): string
    {
        $resumo = $painel['resumo'];
        $matriz = $painel['matriz'];
        $riscos = $painel['riscos'];
        $escopo = $painel['escopo_documento'] ?? [];
        $unidade = $escopo['unidade'] ?? null;
        $governanca = $painel['governanca_unidades'] ?? [];
        $cronograma = $painel['cronograma_tratamento'] ?? ['acoes_tratamento' => [], 'agenda_revisoes' => []];

        $titulo = $unidade
            ? "Plano de Gestão de Riscos — {$unidade['sigla']}"
            : 'Plano de Gestão de Riscos Institucionais';

        $body = '';
        $body .= $this->renderCabecalhoEscopo($titulo, $painel, '1351B4');

        $mitigacaoGlobal = $resumo['indice_mitigacao_medio'] !== null
            ? number_format((float) $resumo['indice_mitigacao_medio'], 1, ',', '.') . '%'
            : 'Sem ações vinculadas';

        $body .= $this->keyValueTable([
            ['Riscos Mapeados no Escopo', (string) $resumo['total_riscos']],
            ['Críticos / Altos', (string) $resumo['criticos_altos']],
            ['Necessidade de Atuação Máxima', (string) $resumo['atuacao_maxima']],
            ['Contingências em Alerta/Acionadas', (string) $resumo['contingencias_alerta_acionadas']],
            ['KRs Expostos / Ações Vinculadas', "{$resumo['krs_expostos']} KRs · {$resumo['entregas_vinculadas']} entregas · {$resumo['projetos_vinculados']} projetos"],
            ['Mitigação Média Real', $mitigacaoGlobal],
        ], [4200, 5160]);

        $body .= $this->heading1('1. Governança e Responsabilidades por Unidade');
        if (!empty($governanca)) {
            $govRows = [];
            foreach ($governanca as $g) {
                $govRows[] = [
                    $g['sigla'],
                    $g['nome'],
                    $g['gestor'],
                    $g['papeis'],
                    "{$g['riscos_gestora']} gest. · {$g['entregas_qtd']} ent. · {$g['contingencias_qtd']} cont.",
                ];
            }
            $body .= $this->styledTable(
                ['Sigla', 'Unidade', 'Gestor Titular', 'Papéis', 'Carteira'],
                $govRows,
                [900, 2360, 2000, 2300, 1800]
            );
        } else {
            $body .= $this->paragraph('Nenhuma unidade vinculada aos riscos do escopo.', ['italic' => true, 'color' => '64748B']);
        }

        $body .= $this->heading1('2. Matriz de Priorização (Relevância × Necessidade de Atuação)');
        $colHeaders = ['Relevância \ Atuação'];
        $widths = [2400];
        foreach ($matriz['colunas'] as $col) {
            $colHeaders[] = $col['label'];
            $widths[] = 1740;
        }
        $matrizRows = [];
        foreach ($matriz['linhas'] as $linha) {
            $row = [$linha['relevancia_label']];
            foreach ($linha['celulas'] as $cel) {
                $row[] = "{$cel['total']} ({$cel['nivel']})";
            }
            $matrizRows[] = $row;
        }
        $body .= $this->styledTable($colHeaders, $matrizRows, $widths);

        if (!empty($painel['exposicao_por_eixo'])) {
            $body .= $this->heading1('3. Exposição Estratégica por Eixo Temático');
            $eixoRows = [];
            foreach ($painel['exposicao_por_eixo'] as $ex) {
                $mit = $ex['mitigacao_media_pct'] !== null
                    ? number_format((float) $ex['mitigacao_media_pct'], 1, ',', '.') . '%'
                    : '-';
                $eixoRows[] = [
                    $ex['nome'],
                    (string) $ex['total_riscos'],
                    (string) $ex['criticos_altos'],
                    (string) $ex['krs_expostos'],
                    (string) $ex['entregas_vinculadas'],
                    $mit,
                ];
            }
            $body .= $this->styledTable(
                ['Eixo Temático', 'Riscos', 'Críticos/Altos', 'KRs', 'Ações', 'Mitigação Real'],
                $eixoRows,
                [4160, 900, 1200, 900, 900, 1300]
            );
        }

        $body .= $this->heading1('4. Plano de Tratamento e Agenda de Revisões');
        if (!empty($cronograma['acoes_tratamento'])) {
            $acRows = [];
            foreach ($cronograma['acoes_tratamento'] as $ac) {
                $sit = $ac['progresso'] !== '-' ? "{$ac['progresso']} ({$ac['situacao']})" : $ac['situacao'];
                $acRows[] = [
                    $ac['risco_codigo'],
                    $ac['tipo'],
                    $ac['titulo'],
                    $ac['responsavel'],
                    $ac['prazo'],
                    $sit,
                ];
            }
            $body .= $this->styledTable(
                ['Risco', 'Instrumento', 'Ação de Tratamento', 'Unidade', 'Prazo', 'Situação'],
                $acRows,
                [800, 1400, 3560, 1000, 1100, 1500]
            );
        } else {
            $body .= $this->paragraph('Nenhuma ação de tratamento vinculada ao escopo.', ['italic' => true, 'color' => '64748B']);
        }

        if (!empty($cronograma['agenda_revisoes'])) {
            $revRows = [];
            foreach ($cronograma['agenda_revisoes'] as $rev) {
                $revRows[] = [
                    $rev['risco_codigo'],
                    $rev['risco_titulo'],
                    $rev['unidade'],
                    $rev['proxima_revisao'],
                    $rev['situacao'],
                ];
            }
            $body .= $this->styledTable(
                ['Risco', 'Evento', 'Unidade', 'Próx. Revisão', 'Situação'],
                $revRows,
                [800, 4060, 1200, 1400, 1900]
            );
        }

        $body .= $this->heading1('5. Fichas Estruturadas (Bow-Tie, Estratégia e Contingências)');
        if (!empty($riscos)) {
            foreach ($riscos as $r) {
                $body .= $this->heading2("{$r['codigo']}. {$r['titulo']}");
                $body .= $this->labeledParagraph('O que é:', $r['descricao_evento']);
                $mitTxt = $r['indice_mitigacao_pct'] !== null
                    ? ' | Mitigação Real ' . number_format((float) $r['indice_mitigacao_pct'], 1, ',', '.') . '%'
                    : '';
                $body .= $this->labeledParagraph(
                    'Classificação:',
                    "Relevância {$r['relevancia_label']} | Necessidade de Atuação {$r['atuacao_label']} | Inerente {$r['nivel_inerente_label']} | Residual {$r['nivel_residual_label']}{$mitTxt} | Status {$r['status_label']}"
                );
                if (!empty($r['responsaveis_siglas'])) {
                    $body .= $this->labeledParagraph('Responsáveis:', $r['responsaveis_siglas']);
                }
                if (!empty($r['alertas_dinamicos']['possui_alerta_gatilho'])) {
                    $ad = $r['alertas_dinamicos'];
                    $body .= $this->labeledParagraph(
                        'Alertas Dinâmicos:',
                        "{$ad['qtd_entregas_atrasadas']} entrega(s) vencida(s) · {$ad['qtd_repactuacoes_pendentes']} repactuação(ões) pendente(s)"
                    );
                }

                if (!empty($r['objetivos'])) {
                    $body .= $this->paragraph('Objetivos e KRs Estratégicos Vinculados:', ['bold' => true, 'color' => '1351B4', 'spaceBefore' => 100, 'spaceAfter' => 40]);
                    foreach ($r['objetivos'] as $ob) {
                        $eixo = !empty($ob['eixo_nome']) ? " ({$ob['eixo_nome']})" : '';
                        $body .= $this->bullet("{$ob['tipo_vinculo_label']}: {$ob['nome']}{$eixo}");
                    }
                }

                if (!empty($r['entregas'])) {
                    $body .= $this->paragraph('Ações Setoriais Vinculadas:', ['bold' => true, 'color' => '1351B4', 'spaceBefore' => 100, 'spaceAfter' => 40]);
                    foreach ($r['entregas'] as $en) {
                        $prog = number_format((float) $en['progresso_realizado'], 1, ',', '.');
                        $atraso = !empty($en['atrasada']) ? ' [Em atraso]' : '';
                        $body .= $this->bullet("[{$en['unidade_sigla']}] {$en['descricao']} — {$en['papel_label']} (Progresso: {$prog}%){$atraso}");
                    }
                }

                if (!empty($r['projetos'])) {
                    $body .= $this->paragraph('Projetos Estruturantes Vinculados:', ['bold' => true, 'color' => '1351B4', 'spaceBefore' => 100, 'spaceAfter' => 40]);
                    foreach ($r['projetos'] as $pr) {
                        $prog = number_format((float) $pr['progresso'], 1, ',', '.');
                        $body .= $this->bullet("{$pr['nome']} ({$pr['papel_label']}) — Progresso: {$prog}%");
                    }
                }

                if (!empty($r['fatores'])) {
                    $body .= $this->paragraph('Fatores / Causas:', ['bold' => true, 'color' => '1351B4', 'spaceBefore' => 100, 'spaceAfter' => 40]);
                    foreach ($r['fatores'] as $f) {
                        $txt = "{$f['tipo_label']} — {$f['titulo']}" . ($f['descricao'] ? ": {$f['descricao']}" : '');
                        $body .= $this->bullet($txt);
                    }
                }

                if (!empty($r['consequencias'])) {
                    $body .= $this->paragraph('Consequências Potenciais:', ['bold' => true, 'color' => '1351B4', 'spaceBefore' => 100, 'spaceAfter' => 40]);
                    foreach ($r['consequencias'] as $c) {
                        $txt = "{$c['dimensao_label']} ({$c['severidade']}) — {$c['titulo']}" . ($c['descricao'] ? ": {$c['descricao']}" : '');
                        $body .= $this->bullet($txt);
                    }
                }

                if (!empty($r['medidas_adotadas'])) {
                    $body .= $this->paragraph('Medidas Adotadas / Em Andamento:', ['bold' => true, 'color' => '1351B4', 'spaceBefore' => 100, 'spaceAfter' => 40]);
                    foreach ($r['medidas_adotadas'] as $m) {
                        $pref = $m['categoria'] ? "{$m['categoria']}: " : '';
                        $desc = $m['descricao'] ? " — {$m['descricao']}" : '';
                        $body .= $this->bullet("{$pref}{$m['titulo']}{$desc}");
                    }
                }

                if (!empty($r['providencias_sugeridas'])) {
                    $body .= $this->paragraph('O que pode ser feito (Providências):', ['bold' => true, 'color' => '1351B4', 'spaceBefore' => 100, 'spaceAfter' => 40]);
                    foreach ($r['providencias_sugeridas'] as $p) {
                        $pref = $p['categoria'] ? "{$p['categoria']}: " : '';
                        $desc = $p['descricao'] ? " — {$p['descricao']}" : '';
                        $body .= $this->bullet("{$pref}{$p['titulo']}{$desc}");
                    }
                }

                if (!empty($r['contingencias'])) {
                    $body .= $this->paragraph('Planos de Contingência:', ['bold' => true, 'color' => '1351B4', 'spaceBefore' => 100, 'spaceAfter' => 40]);
                    foreach ($r['contingencias'] as $cg) {
                        $un = $cg['unidade_sigla'] ? " ({$cg['unidade_sigla']})" : '';
                        $body .= $this->bullet("{$cg['titulo']} [{$cg['status_label']}] — Gatilho: {$cg['gatilho']} | Ação: {$cg['acao_contingencial']}{$un}");
                    }
                }
            }
        } else {
            $body .= $this->paragraph('Nenhum risco institucional cadastrado para os filtros selecionados.', ['italic' => true, 'color' => '64748B']);
        }

        return $body;
    }

    private function buildPlanoContingenciasBody(array $painel): string
    {
        $escopo = $painel['escopo_documento'] ?? [];
        $unidade = $escopo['unidade'] ?? null;
        $pc = $painel['plano_contingencias'] ?? [
            'resumo' => ['total_contingencias' => 0, 'riscos_cobertos' => 0, 'riscos_sem_contingencia' => 0, 'prontas' => 0, 'em_alerta' => 0, 'acionadas' => 0, 'executadas' => 0, 'incidentes_registrados' => 0, 'desvios_entrega_ativos' => 0],
            'matriz_acionamento' => [],
            'riscos_sem_contingencia' => [],
            'historico_incidentes' => [],
        ];
        $resPc = $pc['resumo'];

        $titulo = $unidade
            ? "Plano de Contingências — {$unidade['sigla']}"
            : 'Plano Institucional de Contingências';

        $body = '';
        $body .= $this->renderCabecalhoEscopo($titulo, $painel, 'B91C1C');

        $body .= $this->keyValueTable([
            ['Planos de Contingência Mapeados', (string) $resPc['total_contingencias']],
            ['Prontas / Em Alerta', "{$resPc['prontas']} / {$resPc['em_alerta']}"],
            ['Acionadas / Executadas', "{$resPc['acionadas']} / {$resPc['executadas']}"],
            ['Riscos Cobertos / Sem Plano B', "{$resPc['riscos_cobertos']} / {$resPc['riscos_sem_contingencia']}"],
            ['Incidentes Registrados / Desvios Ativos', "{$resPc['incidentes_registrados']} / {$resPc['desvios_entrega_ativos']}"],
        ], [4200, 5160]);

        $body .= $this->heading1('1. Matriz Operacional de Acionamento Rápido');
        if (!empty($pc['matriz_acionamento'])) {
            $rows = [];
            foreach ($pc['matriz_acionamento'] as $item) {
                $statusTxt = $item['status_label'];
                if (!empty($item['acionado_em'])) {
                    $statusTxt .= " (em {$item['acionado_em']})";
                }
                if (!empty($item['desvios_entrega'])) {
                    $statusTxt .= ' | Desvios: ' . implode('; ', $item['desvios_entrega']);
                }
                $rows[] = [
                    "{$item['risco_codigo']} ({$item['risco_nivel']})\n{$item['contingencia_titulo']}",
                    $item['gatilho'],
                    $item['acao_contingencial'],
                    "{$item['unidade_sigla']}\nGestor: {$item['gestor_executor']}",
                    $statusTxt,
                ];
            }
            $body .= $this->styledTable(
                ['Risco / Contingência', 'Gatilho Objetivo', 'Ação Contingencial', 'Executor / Gestor', 'Status / Desvios'],
                $rows,
                [1700, 2100, 2560, 1500, 1500]
            );
        } else {
            $body .= $this->paragraph('Nenhum plano de contingência cadastrado para os riscos do escopo selecionado.', ['italic' => true, 'color' => '64748B']);
        }

        if (!empty($pc['riscos_sem_contingencia'])) {
            $body .= $this->heading1('2. Lacunas de Cobertura (Riscos Ativos sem Plano B)');
            $lacRows = [];
            foreach ($pc['riscos_sem_contingencia'] as $lac) {
                $lacRows[] = [
                    $lac['codigo'],
                    $lac['titulo'],
                    "{$lac['nivel_inerente']} / {$lac['atuacao']}",
                    $lac['responsaveis'],
                    (string) $lac['desvios_ativos'],
                ];
            }
            $body .= $this->styledTable(
                ['Código', 'Risco Institucional', 'Nível / Atuação', 'Responsáveis', 'Desvios'],
                $lacRows,
                [900, 3960, 1800, 1700, 1000]
            );
        }

        $secHist = !empty($pc['riscos_sem_contingencia']) ? '3' : '2';
        $body .= $this->heading1("{$secHist}. Registro de Incidentes, Repactuações e Acionamentos");
        if (!empty($pc['historico_incidentes'])) {
            $incRows = [];
            foreach ($pc['historico_incidentes'] as $inc) {
                $incRows[] = [
                    $inc['data_ocorrencia'],
                    $inc['origem'],
                    $inc['risco_codigo'],
                    $inc['descricao'],
                    $inc['impacto_real'],
                ];
            }
            $body .= $this->styledTable(
                ['Data', 'Origem', 'Risco', 'Descrição da Ocorrência', 'Impacto Observado'],
                $incRows,
                [1100, 1300, 900, 3660, 2400]
            );
        } else {
            $body .= $this->paragraph('Nenhum incidente ou acionamento registrado para os riscos deste escopo.', ['italic' => true, 'color' => '64748B']);
        }

        return $body;
    }

    private function renderCabecalhoEscopo(string $titulo, array $painel, string $corAccent): string
    {
        $escopo = $painel['escopo_documento'] ?? [];
        $entidade = (string) ($escopo['entidade_nome'] ?? 'Instituição');
        $pl = $escopo['planejamento'] ?? null;
        $unidade = $escopo['unidade'] ?? null;

        $xml = '';
        $xml .= $this->paragraph(mb_strtoupper($entidade), ['bold' => true, 'color' => '475569', 'size' => 20, 'spaceAfter' => 80]);
        $xml .= $this->paragraph($titulo, ['style' => 'Title', 'spaceAfter' => 80]);
        $sub = "Emitido em {$painel['gerado_em']} — Escopo: " . ($escopo['abrangencia_label'] ?? 'Institucional');
        if ($pl) {
            $sub .= " | Ciclo: {$pl['nome']} ({$pl['periodo']})";
        }
        $xml .= $this->paragraph($sub, ['color' => $corAccent, 'bold' => true, 'size' => 20, 'spaceAfter' => 160]);

        $rows = [['Abrangência', (string) ($escopo['abrangencia_label'] ?? 'Institucional')]];
        if ($unidade) {
            $rows[] = ['Unidade / Gestor Titular', "{$unidade['sigla']} — {$unidade['nome']} (" . ($unidade['gestor'] ?: 'Gestor não designado') . ')'];
        }
        if ($pl && (!empty($pl['missao']) || !empty($pl['visao']))) {
            $ref = trim(($pl['missao'] ? "Missão: {$pl['missao']} " : '') . ($pl['visao'] ? "Visão: {$pl['visao']}" : ''));
            $rows[] = ['Referencial Estratégico', $ref];
        }
        if (!empty($escopo['filtros_aplicados'])) {
            $rows[] = ['Filtros Aplicados', implode(' | ', $escopo['filtros_aplicados'])];
        }
        $xml .= $this->keyValueTable($rows, [2800, 6560]);

        return $xml;
    }

    private function wrapDocumentXml(string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="' . self::NS_W . '" xmlns:r="' . self::NS_R . '">'
            . '<w:body>' . $body
            . '<w:sectPr>'
            . '<w:headerReference w:type="default" r:id="rId2"/>'
            . '<w:footerReference w:type="default" r:id="rId3"/>'
            . '<w:pgSz w:w="11906" w:h="16838"/>'
            . '<w:pgMar w:top="1134" w:right="1020" w:bottom="1134" w:left="1020" w:header="567" w:footer="567"/>'
            . '</w:sectPr></w:body></w:document>';
    }

    private function heading1(string $text): string
    {
        return $this->paragraph($text, ['style' => 'Heading1', 'spaceBefore' => 220, 'spaceAfter' => 100]);
    }

    private function heading2(string $text): string
    {
        return $this->paragraph($text, ['style' => 'Heading2', 'spaceBefore' => 180, 'spaceAfter' => 60]);
    }

    private function bullet(string $text): string
    {
        return $this->paragraph('•  ' . $text, ['leftIndent' => 300, 'spaceAfter' => 45]);
    }

    private function labeledParagraph(string $label, string $value): string
    {
        return '<w:p><w:pPr><w:spacing w:after="60"/></w:pPr>'
            . '<w:r><w:rPr><w:b/><w:color w:val="0F172A"/></w:rPr><w:t xml:space="preserve">' . $this->esc($label . ' ') . '</w:t></w:r>'
            . '<w:r><w:t xml:space="preserve">' . $this->esc($value) . '</w:t></w:r>'
            . '</w:p>';
    }

    private function paragraph(string $text, array $opts = []): string
    {
        $pPr = '<w:pPr>';
        if (!empty($opts['style'])) {
            $pPr .= '<w:pStyle w:val="' . $this->esc((string) $opts['style']) . '"/>';
        }
        $before = (int) ($opts['spaceBefore'] ?? 0);
        $after = (int) ($opts['spaceAfter'] ?? 80);
        $pPr .= "<w:spacing w:before=\"{$before}\" w:after=\"{$after}\"/>";
        if (!empty($opts['leftIndent'])) {
            $ind = (int) $opts['leftIndent'];
            $pPr .= "<w:ind w:left=\"{$ind}\"/>";
        }
        $pPr .= '</w:pPr>';

        $rPr = '';
        if (!empty($opts['bold']) || !empty($opts['italic']) || !empty($opts['color']) || !empty($opts['size'])) {
            $rPr = '<w:rPr>';
            if (!empty($opts['bold'])) $rPr .= '<w:b/>';
            if (!empty($opts['italic'])) $rPr .= '<w:i/>';
            if (!empty($opts['color'])) $rPr .= '<w:color w:val="' . $this->esc((string) $opts['color']) . '"/>';
            if (!empty($opts['size'])) {
                $sz = (int) $opts['size'];
                $rPr .= "<w:sz w:val=\"{$sz}\"/><w:szCs w:val=\"{$sz}\"/>";
            }
            $rPr .= '</w:rPr>';
        }

        return '<w:p>' . $pPr . $this->buildRuns($text, $rPr) . '</w:p>';
    }

    private function keyValueTable(array $rows, array $widths): string
    {
        $rowsXml = '';
        foreach ($rows as $row) {
            $rowsXml .= '<w:tr>'
                . $this->tableCell((string) $row[0], $widths[0], true, 'F8FAFC')
                . $this->tableCell((string) $row[1], $widths[1], false)
                . '</w:tr>';
        }
        return $this->wrapTable($rowsXml, $widths);
    }

    private function styledTable(array $headers, array $rows, array $widths): string
    {
        $rowsXml = '<w:tr>';
        foreach ($headers as $idx => $h) {
            $rowsXml .= $this->tableCell((string) $h, $widths[$idx], true, 'F1F5F9');
        }
        $rowsXml .= '</w:tr>';

        foreach ($rows as $row) {
            $rowsXml .= '<w:tr>';
            foreach ($row as $idx => $val) {
                $rowsXml .= $this->tableCell((string) $val, $widths[$idx], $idx === 0);
            }
            $rowsXml .= '</w:tr>';
        }
        return $this->wrapTable($rowsXml, $widths);
    }

    private function tableCell(string $text, int $width, bool $bold, ?string $shadingHex = null): string
    {
        $tcPr = "<w:tcPr><w:tcW w:w=\"{$width}\" w:type=\"dxa\"/>";
        if ($shadingHex) {
            $tcPr .= "<w:shd w:val=\"clear\" w:color=\"auto\" w:fill=\"{$shadingHex}\"/>";
        }
        $tcPr .= '</w:tcPr>';
        $rPr = '<w:rPr>' . ($bold ? '<w:b/>' : '') . '<w:sz w:val="18"/><w:szCs w:val="18"/></w:rPr>';

        return '<w:tc>' . $tcPr . '<w:p><w:pPr><w:spacing w:before="20" w:after="20"/></w:pPr>' . $this->buildRuns($text, $rPr) . '</w:p></w:tc>';
    }

    private function buildRuns(string $text, string $rPr): string
    {
        $lines = preg_split("/\r\n|\n|\r/", $text) ?: [''];
        $xml = '';
        foreach ($lines as $idx => $line) {
            if ($idx > 0) {
                $xml .= '<w:r><w:br/></w:r>';
            }
            $xml .= '<w:r>' . $rPr . '<w:t xml:space="preserve">' . $this->esc($line) . '</w:t></w:r>';
        }
        return $xml;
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

    private function buildHeaderXml(string $orgaoHeader, string $tipoDocumento): string
    {
        $docLabel = $tipoDocumento === 'PLANO_CONTINGENCIAS' ? 'Plano de Contingências' : 'Plano de Gestão de Riscos';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:hdr xmlns:w="' . self::NS_W . '"><w:p><w:pPr><w:jc w:val="right"/></w:pPr>'
            . '<w:r><w:rPr><w:color w:val="64748B"/><w:sz w:val="16"/></w:rPr>'
            . '<w:t xml:space="preserve">' . $this->esc("{$orgaoHeader} — {$docLabel}") . '</w:t></w:r></w:p></w:hdr>';
    }

    private function buildFooterXml(string $geradoEm): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:ftr xmlns:w="' . self::NS_W . '"><w:p><w:pPr><w:jc w:val="right"/></w:pPr>'
            . '<w:r><w:rPr><w:color w:val="64748B"/><w:sz w:val="16"/></w:rPr>'
            . '<w:t xml:space="preserve">' . $this->esc("Emitido em {$geradoEm}   |   Página ") . '</w:t></w:r>'
            . '<w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText xml:space="preserve"> PAGE </w:instrText></w:r>'
            . '<w:r><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:rPr><w:color w:val="64748B"/><w:sz w:val="16"/></w:rPr><w:t>1</w:t></w:r>'
            . '<w:r><w:fldChar w:fldCharType="end"/></w:r></w:p></w:ftr>';
    }

    private function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:styles xmlns:w="' . self::NS_W . '">'
            . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Calibri"/><w:color w:val="1F2937"/><w:sz w:val="20"/><w:szCs w:val="20"/></w:rPr></w:rPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:rPr><w:b/><w:color w:val="0F172A"/><w:sz w:val="40"/><w:szCs w:val="40"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Subtitle"><w:name w:val="Subtitle"/><w:rPr><w:b/><w:color w:val="1351B4"/><w:sz w:val="22"/><w:szCs w:val="22"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:pBdr><w:bottom w:val="single" w:sz="12" w:space="4" w:color="1351B4"/></w:pBdr></w:pPr><w:rPr><w:b/><w:color w:val="0F172A"/><w:sz w:val="26"/><w:szCs w:val="26"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/></w:pPr><w:rPr><w:b/><w:color w:val="1351B4"/><w:sz w:val="22"/><w:szCs w:val="22"/></w:rPr></w:style>'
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
