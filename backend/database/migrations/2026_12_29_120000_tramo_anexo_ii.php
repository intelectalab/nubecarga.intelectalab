<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Tabla oficial de tramos: kilómetros virtuales y valor por tonelada desde Lima (docs 05, 13, 47 y 48). La usará la detracción.
// Una norma nueva se agrega con otra migración que cierra la vigencia de esta. Nunca se cambia una cifra ya cargada.
return new class extends Migration
{
    private const NORMA = 'D.S. 022-2025-MTC';

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE tramo_anexo_ii (
                id uuid PRIMARY KEY,
                tarifario_id uuid NOT NULL REFERENCES tarifario_referencial_mtc (id),
                origen varchar(40) NOT NULL DEFAULT 'Lima',
                carretera varchar(160) NOT NULL, -- la norma da valores distintos al mismo destino según el camino
                destino varchar(80) NOT NULL,
                -- Distancia que fija la norma. No es la real: nunca se usa para costos ni odómetros.
                km_virtual_acumulado numeric(7, 2) NOT NULL CHECK (km_virtual_acumulado > 0),
                valor_tm_centimos integer NOT NULL CHECK (valor_tm_centimos > 0),
                moneda char(3) NOT NULL DEFAULT 'PEN',
                UNIQUE (tarifario_id, carretera, destino)
            );
            REVOKE ALL ON tramo_anexo_ii FROM nubecarga_app;
            GRANT SELECT ON tramo_anexo_ii TO nubecarga_app;
            ALTER TABLE ruta ADD COLUMN tramo_anexo_ii_id uuid REFERENCES tramo_anexo_ii (id);
        SQL);

        $tarifario = Str::ulid()->toRfc4122();
        DB::table('tarifario_referencial_mtc')->insert([
            // El decreto no dice desde cuándo rige: vale la regla general, el día siguiente a su publicación.
            'id' => $tarifario, 'norma_sustento' => self::NORMA, 'anexo' => 2, 'fecha_publicacion' => '2025-12-30', 'fecha_inicio_vigencia' => '2025-12-31',
            'fuente_url' => 'https://busquedas.elperuano.pe/dispositivo/NL/2472617-8', 'estado' => 'VIGENTE',
        ]);

        $archivo = new SplFileObject(database_path('datos/anexo-ii-ds-022-2025-mtc.csv'));
        $archivo->setFlags(SplFileObject::READ_CSV | SplFileObject::READ_AHEAD | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);
        $archivo->setCsvControl(',', '"', '');
        $filas = [];
        foreach ($archivo as $n => $fila) {
            if ($n > 0) {
                [$carretera, $destino, , $km, $soles] = $fila;
                $filas[] = [
                    'id' => Str::ulid()->toRfc4122(), 'tarifario_id' => $tarifario, 'carretera' => $carretera, 'destino' => $destino,
                    'km_virtual_acumulado' => $km, 'valor_tm_centimos' => (int) str_replace('.', '', $soles), // «157.48» son 15748 céntimos.
                ];
            }
        }
        DB::table('tramo_anexo_ii')->insert($filas);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE ruta DROP COLUMN tramo_anexo_ii_id; DROP TABLE tramo_anexo_ii;');
        DB::table('tarifario_referencial_mtc')->where('norma_sustento', self::NORMA)->where('anexo', 2)->delete();
    }
};
