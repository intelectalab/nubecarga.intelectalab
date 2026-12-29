<?php

namespace App\Compartido\Excel;

use DateTimeInterface;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Excel con el diseño de NubeCarga. Lo usan todas las listas. */
final class LibroExcel
{
    /**
     * @param  array<string, float>  $columnas  título => ancho
     * @param  iterable<list<string|int|float|DateTimeInterface|null>>  $filas
     */
    public static function descargar(string $archivo, string $titulo, string $detalle, array $columnas, iterable $filas): BinaryFileResponse
    {
        $ruta = tempnam(sys_get_temp_dir(), 'nubecarga');
        $normal = new Style(fontSize: 11, fontName: 'Calibri');
        $fecha = $normal->withFormat('dd/mm/yyyy hh:mm');
        $cabecera = $normal->withFontBold(true)->withFontColor('FFFFFF')->withBackgroundColor('0B2A5B');

        $libro = new Writer;
        $libro->openToFile($ruta);
        $hoja = $libro->getCurrentSheet();
        $hoja->setName(mb_substr($titulo, 0, 31));
        $hoja->setSheetView((new SheetView)->withFreezeRow(5)->withShowGridLines(false));
        foreach (array_values($columnas) as $i => $ancho) {
            $hoja->setColumnWidth($ancho, $i + 1);
        }

        $libro->addRow(new Row([new StringCell($titulo, $normal->withFontBold(true)->withFontSize(16)->withFontColor('0B2A5B'))]));
        $libro->addRow(new Row([new StringCell($detalle, $normal->withFontColor('5B6778'))]));
        $libro->addRow(new Row([]));
        $libro->addRow(new Row(array_map(fn (string $t) => new StringCell($t, $cabecera), array_keys($columnas))));
        foreach ($filas as $fila) {
            $libro->addRow(new Row(array_map(fn ($v) => match (true) {
                $v === null, $v === '' => new EmptyCell(null, $normal),
                $v instanceof DateTimeInterface => new DateTimeCell($v, $fecha),
                is_int($v), is_float($v) => new NumericCell($v, $normal),
                // Siempre como texto: un nombre que empiece con «=» no se ejecuta como fórmula.
                default => new StringCell((string) $v, $normal),
            }, $fila)));
        }
        $libro->close();

        return (new BinaryFileResponse($ruta, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, private',
        ]))->setContentDisposition('attachment', $archivo)->deleteFileAfterSend();
    }
}
