<?php

namespace App\Compartido\Pdf;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

/** Convierte una plantilla propia en PDF, dentro del servidor y sin salir a internet. Lo escrito por personas debe llegar ya escapado por Blade. */
final class DocumentoPdf
{
    public static function desde(string $html, string $titulo, string $pie): string
    {
        $carpeta = storage_path('framework/cache/pdf');
        File::ensureDirectoryExists($carpeta);

        $opciones = new Options;
        // Nada de internet, de archivos del servidor ni de código dentro del documento: las imágenes van incrustadas.
        $opciones->setIsRemoteEnabled(false)->setIsPhpEnabled(false)->setIsJavascriptEnabled(false);
        $opciones->setAllowedProtocols(['data://']);
        $opciones->setChroot([$carpeta]);
        $opciones->setTempDir($carpeta)->setFontCache($carpeta);
        $opciones->setDefaultFont('Helvetica')->setIsFontSubsettingEnabled(true);

        $pdf = new Dompdf($opciones);
        $pdf->setPaper('A4');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();
        $pdf->addInfo('Title', $titulo);
        $lienzo = $pdf->getCanvas();
        $letra = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $lienzo->page_text(32, $lienzo->get_height() - 32, $pie, $letra, 7, [0.36, 0.4, 0.47]);
        $lienzo->page_text($lienzo->get_width() - 85, $lienzo->get_height() - 32, 'Página {PAGE_NUM} de {PAGE_COUNT}', $letra, 7, [0.36, 0.4, 0.47]);

        return (string) $pdf->output();
    }
}
