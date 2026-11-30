<?php

declare(strict_types=1);

namespace App\V2\Relatorio\DocumentoPlanejamento;

use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Gera o PDF editorial do Documento Final do Planejamento usando DomPDF.
 */
class DocumentoPlanejamentoPdfExporter
{
    public function render(array $documento): string
    {
        $fontDir = storage_path('fonts');
        if (!is_dir($fontDir)) {
            mkdir($fontDir, 0775, true);
        }

        $pdf = Pdf::loadView('relatorios.documento-planejamento-pdf', [
            'doc' => $documento,
        ]);

        $pdf->setPaper('a4', 'portrait');
        $pdf->setOption('defaultFont', 'DejaVu Sans');
        $pdf->setOption('isRemoteEnabled', false);

        return $pdf->output();
    }
}
