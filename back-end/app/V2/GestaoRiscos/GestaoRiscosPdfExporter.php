<?php

declare(strict_types=1);

namespace App\V2\GestaoRiscos;

use Barryvdh\DomPDF\Facade\Pdf;

class GestaoRiscosPdfExporter
{
    public function render(array $painel, string $tipoDocumento = 'PLANO_RISCOS'): string
    {
        $fontDir = storage_path('fonts');
        if (!is_dir($fontDir)) {
            mkdir($fontDir, 0775, true);
        }

        $view = $tipoDocumento === 'PLANO_CONTINGENCIAS'
            ? 'relatorios.gestao-riscos-contingencias-pdf'
            : 'relatorios.gestao-riscos-pdf';

        $pdf = Pdf::loadView($view, [
            'painel' => $painel,
            'catalogos' => GestaoRiscosCatalogos::catalogosParaFrontEnd(),
        ]);

        $pdf->setPaper('a4', 'portrait');
        $pdf->setOption('defaultFont', 'DejaVu Sans');
        $pdf->setOption('isRemoteEnabled', false);

        return $pdf->output();
    }
}
