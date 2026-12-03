<?php

declare(strict_types=1);

namespace App\V2\Relatorio\DocumentoPlanejamento;

use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Frame;
use Dompdf\Options;
use Illuminate\Support\Facades\View;

/**
 * Gera o PDF em padrão ABNT do Documento Final do Planejamento usando DomPDF em duas passagens.
 */
class DocumentoPlanejamentoPdfExporter
{
    private const MAX_PASSES = 3;
    private const A4_WIDTH_PT = 595.28;
    private const A4_HEIGHT_PT = 841.89;
    private const MARGIN_2CM_PT = 56.69;
    private const DIVISORIA_RGB = [15 / 255, 43 / 255, 76 / 255];

    public function render(array $documento): string
    {
        $fontDir = storage_path('fonts');
        if (!is_dir($fontDir)) {
            mkdir($fontDir, 0775, true);
        }

        $tocPaginas = [];
        $resultado = null;

        for ($pass = 1; $pass <= self::MAX_PASSES; $pass++) {
            $resultado = $this->renderPass($documento, $tocPaginas, $pass > 1);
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
     * Executa uma passagem completa de renderização capturando páginas reais do sumário e desenhando a numeração ABNT.
     *
     * @return array{output: string, tocPaginasAbnt: array<string, int>}
     */
    private function renderPass(array $documento, array $tocPaginas, bool $desenharPaginacao): array
    {
        $isPaisagem = (($documento['opcoes']['orientacao'] ?? 'paisagem') === 'paisagem');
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

        $html = View::make('relatorios.documento-planejamento-pdf', [
            'doc' => $documento,
            'sumarioPaginas' => $tocPaginas,
            'fontePdf' => $fonteBase,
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

        $tocPaginasAbnt = [];
        foreach ($tocPaginasFisicas as $id => $paginaFisica) {
            $tocPaginasAbnt[$id] = max(1, (int) $paginaFisica - 1);
        }

        return [
            'output' => $dompdf->output(),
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

    /**
     * Registra Liberation Sans (metricamente idêntica à Arial, licença OFL) sob a família "Arial" no DomPDF.
     */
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
