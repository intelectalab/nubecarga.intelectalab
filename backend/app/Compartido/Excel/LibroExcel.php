<?php

namespace App\Compartido\Excel;

use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\HeaderFooter;
use OpenSpout\Writer\XLSX\Options\PageMargin;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Excel con el diseño de NubeCarga. Lo usan todas las listas. */
final class LibroExcel
{
    /** Los mismos colores del tema de la web (globals.css). */
    private const AZUL = '0B2A5B';

    private const ROJO = 'E2231A';

    private const TINTA = '0D1626';

    private const GRIS = '5B6778';

    private const LINEA = 'DCE3EE';

    private const FRANJA = 'F4F6FA';

    private const TONOS = [
        'ok' => ['0E7C4A', 'E8F5EE'],
        'alerta' => ['6B4A09', 'FDF3E3'],
        'critico' => ['BE2016', 'FDECEB'],
        'neutro' => [self::GRIS, self::LINEA],
    ];

    private const FILA_DE_TITULOS = 5;

    // El espacio es solo visual: el dato guardado no cambia.
    private const TEXTO = '" "@';

    private const NUMERO = '#,##0"  "';

    private const DECIMAL = '#,##0.00"  "';

    private const FECHA = '" "dd/mm/yyyy hh:mm';

    private const DIA = '" "dd/mm/yyyy';

    /** @var array<string, Style> */
    private array $estilos = [];

    /** @param list<float> $anchos */
    private function __construct(private readonly array $anchos) {}

    /**
     * @param  array<string, float>  $columnas  título => ancho
     * @param  iterable<list<string|int|float|DateTimeInterface|Marca|null>>  $filas
     */
    public static function descargar(string $archivo, string $titulo, string $detalle, array $columnas, iterable $filas): BinaryFileResponse
    {
        $ruta = tempnam(sys_get_temp_dir(), 'nubecarga');
        (new self(array_values($columnas)))->escribir($ruta, $titulo, $detalle, array_keys($columnas), $filas);

        return (new BinaryFileResponse($ruta, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, private',
        ]))->setContentDisposition('attachment', $archivo)->deleteFileAfterSend();
    }

    /** @param list<string> $titulos */
    private function escribir(string $ruta, string $titulo, string $detalle, array $titulos, iterable $filas): void
    {
        $ultima = count($titulos) - 1;
        $libro = new Writer(new Options(
            // Al imprimir: hoja echada, todas las columnas a lo ancho y número de página.
            pageMargin: new PageMargin(top: 0.5, right: 0.4, bottom: 0.6, left: 0.4),
            pageSetup: new PageSetup(PageOrientation::LANDSCAPE, PaperSize::A4, fitToHeight: 0, fitToWidth: 1),
            // Con &amp; porque la librería no escapa el pie, y un & suelto daña el archivo.
            headerFooter: new HeaderFooter(oddFooter: '&amp;L&amp;8NubeCarga&amp;R&amp;8Página &amp;P de &amp;N'),
        ));
        $libro->openToFile($ruta);
        $hoja = $libro->getCurrentSheet();
        $hoja->setName(mb_substr($titulo, 0, 31));
        $hoja->setSheetView((new SheetView)->withFreezeRow(self::FILA_DE_TITULOS + 1)->withShowGridLines(false));
        $hoja->setPrintTitleRows('$'.self::FILA_DE_TITULOS.':$'.self::FILA_DE_TITULOS);
        foreach ($this->anchos as $i => $ancho) {
            $hoja->setColumnWidth($ancho, $i + 1);
        }

        $franja = $this->base()->withBackgroundColor(self::AZUL)->withFontColor('FFFFFF')->withFontBold(true);
        $cabecera = array_map(fn () => new EmptyCell(null, $franja), $titulos);
        if ($ultima > 0) {
            $cabecera[$ultima] = new StringCell('NubeCarga', $franja->withFontSize(12)->withFontItalic(true)->withCellAlignment(CellAlignment::RIGHT));
        }
        $cabecera[0] = new StringCell($titulo, $franja->withFontSize(18)->withFormat(self::TEXTO));
        $libro->addRow(new Row($cabecera, 36));
        // Con un espacio, porque la librería omite las filas vacías.
        $libro->addRow(new Row(array_map(fn () => new StringCell(' ', $this->base()->withBackgroundColor(self::ROJO)), $titulos), 3));
        $libro->addRow(new Row([new StringCell($detalle, $this->base()->withFontColor(self::GRIS)->withFormat(self::TEXTO))], 26));
        $libro->addRow(new Row([new StringCell(' ', $this->base())], 6));

        $titular = $this->base()->withFontBold(true)->withFontColor('FFFFFF')->withBackgroundColor(self::AZUL)->withFormat(self::TEXTO)->withShouldWrapText(true);
        // Cada título se alinea como los datos de su columna.
        $titular = fn (array $fila) => new Row(array_map(fn (string $t, mixed $v) => new StringCell($t, $titular->withCellAlignment(match (true) {
            is_int($v), is_float($v) => CellAlignment::RIGHT,
            $v instanceof Marca => CellAlignment::CENTER,
            default => CellAlignment::LEFT,
        })), $titulos, array_pad(array_values($fila), count($titulos), null)), 28);

        $n = 0;
        foreach ($filas as $fila) {
            if ($n === 0) {
                $libro->addRow($titular($fila));
            }
            $par = $n++ % 2 === 1;
            $celdas = [];
            foreach (array_values($fila) as $i => $valor) {
                $celdas[] = $this->celda($valor, $i, $par);
            }
            $libro->addRow(new Row($celdas, $this->alto($fila)));
        }
        if ($n === 0) {
            $libro->addRow($titular([]));
        } else {
            $hoja->setAutoFilter(new AutoFilter(0, self::FILA_DE_TITULOS, $ultima, self::FILA_DE_TITULOS + $n));
        }
        $libro->close();
    }

    private function celda(mixed $v, int $columna, bool $par): Cell
    {
        $tipo = match (true) {
            $v instanceof Marca => $v->tono,
            $v instanceof Dia => 'dia',
            $v instanceof DateTimeInterface => 'fecha',
            is_int($v) => 'numero',
            is_float($v) => 'decimal',
            default => $columna === 0 ? 'principal' : 'texto',
        };
        $estilo = $this->estilos[$tipo.($par ? ' par' : '')] ??= $this->estilo($tipo, $par);

        return match (true) {
            $v === null, $v === '', $v instanceof Dia && $v->fecha === null => new EmptyCell(null, $estilo),
            $v instanceof Marca => new StringCell($v->texto, $estilo),
            $v instanceof Dia => new DateTimeCell($v->fecha, $estilo),
            $v instanceof DateTimeInterface => new DateTimeCell($v, $estilo),
            is_int($v), is_float($v) => new NumericCell($v, $estilo),
            // Siempre como texto: un nombre que empiece con «=» no se ejecuta como fórmula.
            default => new StringCell((string) $v, $estilo),
        };
    }

    private function estilo(string $tipo, bool $par): Style
    {
        $e = $this->base()->withBorder(new Border(new BorderPart(BorderName::BOTTOM, self::LINEA, BorderWidth::THIN)));
        if ($par) {
            $e = $e->withBackgroundColor(self::FRANJA);
        }
        if (isset(self::TONOS[$tipo])) {
            [$letra, $fondo] = self::TONOS[$tipo];

            return $e->withFontBold(true)->withFontColor($letra)->withBackgroundColor($fondo)->withCellAlignment(CellAlignment::CENTER);
        }

        return match ($tipo) {
            'fecha' => $e->withFormat(self::FECHA)->withCellAlignment(CellAlignment::LEFT),
            'dia' => $e->withFormat(self::DIA)->withCellAlignment(CellAlignment::LEFT),
            'numero' => $e->withFormat(self::NUMERO)->withCellAlignment(CellAlignment::RIGHT),
            'decimal' => $e->withFormat(self::DECIMAL)->withCellAlignment(CellAlignment::RIGHT),
            'principal' => $e->withFormat(self::TEXTO)->withFontBold(true)->withShouldWrapText(true),
            default => $e->withFormat(self::TEXTO)->withShouldWrapText(true),
        };
    }

    private function base(): Style
    {
        return new Style(fontSize: 11, fontColor: self::TINTA, fontName: 'Calibri', cellVerticalAlignment: CellVerticalAlignment::CENTER);
    }

    /** Excel no agranda solo una fila con alto fijo: se calcula según el texto más largo. */
    private function alto(array $fila): float
    {
        $lineas = 1;
        foreach (array_values($fila) as $i => $v) {
            if (is_string($v)) {
                $ancho = max(1, $this->anchos[$i] ?? 20);
                $largo = mb_strlen($v);
                // Al partir por palabras se pierde un poco de cada línea.
                $lineas = max($lineas, $largo <= $ancho ? 1 : (int) ceil($largo * 1.1 / $ancho));
            }
        }

        // 409 es el máximo de Excel.
        return min(409, 22 + 15 * ($lineas - 1));
    }
}
