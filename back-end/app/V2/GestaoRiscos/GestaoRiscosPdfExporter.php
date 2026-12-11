<?php

declare(strict_types=1);

namespace App\V2\GestaoRiscos;

use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Frame;
use Dompdf\Options;
use Illuminate\Support\Facades\View;

/**
 * Gera os PDFs de Gestão de Riscos e Plano de Contingências no padrão editorial ABNT
 * do Documento Final do Planejamento (Capa, Folha de Rosto, Sumário com paginação real em 2-3 passagens,
 * divisórias #0F2B4C full-bleed, corpo Arial 12pt, numeração ABNT superior direita e matrizes heatmap).
 */
class GestaoRiscosPdfExporter
{
    private const MAX_PASSES = 3;
    private const A4_WIDTH_PT = 595.28;
    private const A4_HEIGHT_PT = 841.89;
    private const MARGIN_2CM_PT = 56.69;
    private const DIVISORIA_RGB = [15 / 255, 43 / 255, 76 / 255];

    public function render(array $painel, string $tipoDocumento = 'PLANO_RISCOS'): string
    {
        $fontDir = storage_path('fonts');
        if (!is_dir($fontDir)) {
            mkdir($fontDir, 0775, true);
        }

        $tocPaginas = [];
        $resultado = null;

        for ($pass = 1; $pass <= self::MAX_PASSES; $pass++) {
            $resultado = $this->renderPass($painel, $tipoDocumento, $tocPaginas, $pass > 1);
            if ($pass === 1) {
                $tocPaginas = $resultado['tocPaginasAbnt'];
                continue;
            }
            if ($resultado['tocPaginasAbnt'] === $tocPaginas) {
                break;
            }
            $tocPaginas = $resultado['tocPaginasAbnt'];
        }

        return $resultado['output'];
    }

    /**
     * @return array<int, array{codigo: string, rotulo: string, id: string, titulo: string, subsecoes: array<int, array{codigo: string, id: string, titulo: string}>}>
     */
    public static function estruturaCapitulos(string $tipoDocumento): array
    {
        if ($tipoDocumento === 'PLANO_CONTINGENCIAS') {
            return [
                [
                    'codigo' => '1',
                    'rotulo' => 'CAPÍTULO 01',
                    'id' => 'cap-1',
                    'titulo' => 'Panorama de Prontidão e Cobertura',
                    'subsecoes' => [
                        ['codigo' => '1.1', 'id' => 'sec-1-1', 'titulo' => 'Síntese da Capacidade de Resposta e Prontidão'],
                        ['codigo' => '1.2', 'id' => 'sec-1-2', 'titulo' => 'Distribuição de Criticidade (Matriz Probabilidade × Impacto)'],
                    ],
                ],
                [
                    'codigo' => '2',
                    'rotulo' => 'CAPÍTULO 02',
                    'id' => 'cap-2',
                    'titulo' => 'Matriz Operacional de Acionamento Rápido',
                    'subsecoes' => [
                        ['codigo' => '2.1', 'id' => 'sec-2-1', 'titulo' => 'Protocolos, Gatilhos Objetivos e Planos B'],
                    ],
                ],
                [
                    'codigo' => '3',
                    'rotulo' => 'CAPÍTULO 03',
                    'id' => 'cap-3',
                    'titulo' => 'Lacunas de Cobertura e Histórico de Incidentes',
                    'subsecoes' => [
                        ['codigo' => '3.1', 'id' => 'sec-3-1', 'titulo' => 'Lacunas de Cobertura (Riscos Ativos sem Plano B)'],
                        ['codigo' => '3.2', 'id' => 'sec-3-2', 'titulo' => 'Registro de Incidentes, Repactuações e Acionamentos'],
                    ],
                ],
            ];
        }

        return [
            [
                'codigo' => '1',
                'rotulo' => 'CAPÍTULO 01',
                'id' => 'cap-1',
                'titulo' => 'Governança e Panorama Consolidado',
                'subsecoes' => [
                    ['codigo' => '1.1', 'id' => 'sec-1-1', 'titulo' => 'Panorama Consolidado da Carteira de Riscos'],
                    ['codigo' => '1.2', 'id' => 'sec-1-2', 'titulo' => 'Governança e Responsabilidades por Unidade'],
                ],
            ],
            [
                'codigo' => '2',
                'rotulo' => 'CAPÍTULO 02',
                'id' => 'cap-2',
                'titulo' => 'Metodologia e Matrizes de Risco',
                'subsecoes' => [
                    ['codigo' => '2.1', 'id' => 'sec-2-1', 'titulo' => 'Parâmetros de Classificação Institucional'],
                    ['codigo' => '2.2', 'id' => 'sec-2-2', 'titulo' => 'Matriz de Priorização (Relevância × Atuação)'],
                    ['codigo' => '2.3', 'id' => 'sec-2-3', 'titulo' => 'Matriz de Risco (Probabilidade × Impacto)'],
                ],
            ],
            [
                'codigo' => '3',
                'rotulo' => 'CAPÍTULO 03',
                'id' => 'cap-3',
                'titulo' => 'Exposição Estratégica e Inventário de Riscos',
                'subsecoes' => [
                    ['codigo' => '3.1', 'id' => 'sec-3-1', 'titulo' => 'Exposição Estratégica por Eixo Temático'],
                    ['codigo' => '3.2', 'id' => 'sec-3-2', 'titulo' => 'Inventário Consolidado de Riscos'],
                ],
            ],
            [
                'codigo' => '4',
                'rotulo' => 'CAPÍTULO 04',
                'id' => 'cap-4',
                'titulo' => 'Plano de Tratamento e Agenda de Revisões',
                'subsecoes' => [
                    ['codigo' => '4.1', 'id' => 'sec-4-1', 'titulo' => 'Ações de Tratamento e Mitigação'],
                    ['codigo' => '4.2', 'id' => 'sec-4-2', 'titulo' => 'Agenda de Revisões Periódicas'],
                ],
            ],
            [
                'codigo' => '5',
                'rotulo' => 'CAPÍTULO 05',
                'id' => 'cap-5',
                'titulo' => 'Fichas Estruturadas de Riscos (Bow-Tie)',
                'subsecoes' => [
                    ['codigo' => '5.1', 'id' => 'sec-5-1', 'titulo' => 'Detalhamento Analítico dos Riscos Institucionais'],
                ],
            ],
        ];
    }

    /**
     * Formata item de medida/providência sem duplicar prefixo quando categoria e título são idênticos.
     */
    public static function formatarMedidaTexto(array $item): array
    {
        $cat = trim((string) ($item['categoria'] ?? ''));
        $tit = trim((string) ($item['titulo'] ?? ''));
        $desc = trim((string) ($item['descricao'] ?? ''));

        $mostrarCat = $cat !== '' && mb_strtolower($cat, 'UTF-8') !== mb_strtolower($tit, 'UTF-8');

        return [
            'categoria' => $mostrarCat ? $cat : '',
            'titulo' => $tit,
            'descricao' => $desc,
        ];
    }

    /**
     * @return array{output: string, tocPaginasAbnt: array<string, int>}
     */
    private function renderPass(array $painel, string $tipoDocumento, array $tocPaginas, bool $desenharPaginacao): array
    {
        $orientacao = strtolower((string) ($painel['opcoes_documento']['orientacao'] ?? 'paisagem'));
        $isPaisagem = ($orientacao !== 'retrato');
        $paperWidthPt = $isPaisagem ? self::A4_HEIGHT_PT : self::A4_WIDTH_PT;
        $paperHeightPt = $isPaisagem ? self::A4_WIDTH_PT : self::A4_HEIGHT_PT;
        $paperOrientation = $isPaisagem ? 'landscape' : 'portrait';

        $options = new Options();
        $options->set('fontDir', storage_path('fonts'));
        $options->set('fontCache', storage_path('fonts'));
        $options->set('tempDir', sys_get_temp_dir());
        $options->set('chroot', realpath(base_path()) ?: base_path());
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', $this->resolverFonteBase());

        $dompdf = new Dompdf($options);
        $fonteBase = $this->registrarFonteArial($dompdf);

        $view = $tipoDocumento === 'PLANO_CONTINGENCIAS'
            ? 'relatorios.gestao-riscos-contingencias-pdf'
            : 'relatorios.gestao-riscos-pdf';

        $html = View::make($view, [
            'painel' => $painel,
            'catalogos' => GestaoRiscosCatalogos::catalogosParaFrontEnd(),
            'capitulos' => self::estruturaCapitulos($tipoDocumento),
            'sumarioPaginas' => $tocPaginas,
            'fontePdf' => $fonteBase,
            'paisagem' => $isPaisagem,
        ])->render();

        $tocPaginasFisicas = [];
        $paginasSemNumero = [];
        $paginasDivisoriaPintadas = [];

        $callbacks = [
            [
                'event' => 'begin_frame',
                'f' => static function (Frame $frame, Canvas $canvas) use (&$tocPaginasFisicas, &$paginasSemNumero, &$paginasDivisoriaPintadas, $paperWidthPt, $paperHeightPt): void {
                    $node = $frame->get_node();
                    if (!$node || !method_exists($node, 'getAttribute')) {
                        return;
                    }

                    $paginaAtual = $canvas->get_page_number();

                    if ($node->getAttribute('data-divisoria-bg') === '1' && !isset($paginasDivisoriaPintadas[$paginaAtual])) {
                        $paginasDivisoriaPintadas[$paginaAtual] = true;
                        $canvas->filled_rectangle(0, 0, $paperWidthPt, $paperHeightPt, self::DIVISORIA_RGB);
                    }

                    $tocId = (string) $node->getAttribute('data-toc-id');
                    if ($tocId !== '' && !isset($tocPaginasFisicas[$tocId])) {
                        $tocPaginasFisicas[$tocId] = $paginaAtual;
                    }

                    if ($node->getAttribute('data-no-num') === '1') {
                        $paginasSemNumero[$paginaAtual] = true;
                    }
                },
            ],
        ];

        if ($desenharPaginacao) {
            $callbacks[] = [
                'event' => 'end_document',
                'f' => static function (int $pageNumber, int $pageCount, Canvas $canvas, FontMetrics $fontMetrics) use (&$paginasSemNumero, $fonteBase, $paperWidthPt): void {
                    if ($pageNumber <= 1 || isset($paginasSemNumero[$pageNumber])) {
                        return;
                    }

                    $numeroAbnt = (string) ($pageNumber - 1);
                    $font = $fontMetrics->getFont($fonteBase, 'normal') ?: $fontMetrics->getFont('DejaVu Sans', 'normal');
                    $tamanhoPt = 10.0;
                    $largura = $fontMetrics->getTextWidth($numeroAbnt, $font, $tamanhoPt);
                    $x = $paperWidthPt - self::MARGIN_2CM_PT - $largura;
                    $y = self::MARGIN_2CM_PT - $tamanhoPt;

                    $canvas->text($x, $y, $numeroAbnt, $font, $tamanhoPt, [0.07, 0.07, 0.07]);
                },
            ];
        }

        $dompdf->setCallbacks($callbacks);
        $dompdf->setPaper('a4', $paperOrientation);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();

        $output = $dompdf->output();
        unset($dompdf, $html, $callbacks);
        gc_collect_cycles();

        $tocPaginasAbnt = [];
        foreach ($tocPaginasFisicas as $id => $paginaFisica) {
            $tocPaginasAbnt[$id] = max(1, (int) $paginaFisica - 1);
        }

        return [
            'output' => $output,
            'tocPaginasAbnt' => $tocPaginasAbnt,
        ];
    }

    private function resolverFonteBase(): string
    {
        $libDir = base_path('resources/fonts/liberation');
        if (is_file($libDir . DIRECTORY_SEPARATOR . 'LiberationSans-Regular.ttf')) {
            return 'Arial';
        }
        return 'DejaVu Sans';
    }

    private function registrarFonteArial(Dompdf $dompdf): string
    {
        $libDir = base_path('resources/fonts/liberation');
        $variantes = [
            ['weight' => 'normal', 'style' => 'normal', 'file' => 'LiberationSans-Regular.ttf'],
            ['weight' => 'bold', 'style' => 'normal', 'file' => 'LiberationSans-Bold.ttf'],
            ['weight' => 'normal', 'style' => 'italic', 'file' => 'LiberationSans-Italic.ttf'],
            ['weight' => 'bold', 'style' => 'italic', 'file' => 'LiberationSans-BoldItalic.ttf'],
        ];

        $fm = $dompdf->getFontMetrics();
        $families = $fm->getFontFamilies();
        $fontDir = storage_path('fonts');

        if (isset($families['arial']['normal']) && is_file($fontDir . DIRECTORY_SEPARATOR . basename($families['arial']['normal']) . '.ttf')) {
            return 'Arial';
        }

        $todosOk = true;
        foreach ($variantes as $v) {
            $caminho = $libDir . DIRECTORY_SEPARATOR . $v['file'];
            if (!is_file($caminho)) {
                $todosOk = false;
                break;
            }
            $uri = 'file://' . str_replace('\\', '/', $caminho);
            if (!$fm->registerFont(['family' => 'Arial', 'weight' => $v['weight'], 'style' => $v['style']], $uri)) {
                $todosOk = false;
            }
        }

        return $todosOk ? 'Arial' : 'DejaVu Sans';
    }
}
