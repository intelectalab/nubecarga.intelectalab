<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Carga útil que fija la norma para cada configuración (docs 05 y 47). La usará la detracción: no es la carga real de una unidad.
// Una norma nueva se agrega con otra migración que cierra la vigencia anterior. Nunca se cambia una cifra ya cargada.
return new class extends Migration
{
    private const TONELADAS = [
        10 => ['C2'],
        15 => ['C3'],
        17 => ['T2B1', 'C2RB1'],
        18 => ['C4'],
        20 => ['8X4'],
        22 => ['T2S2', 'T3S1', 'C2RB2', 'C3RB1'],
        25 => ['C4RB1'],
        26 => ['T2Se2', 'C2R2', 'T3S2S1S2', 'T3Se2S1Se2'],
        27 => ['T3S2', 'C3RB2', '8X4RB1', 'T3S2S2', 'T3Se2Se2'],
        28 => ['T2S3', '8X4R2', '8X4R4'],
        29 => ['C4R3', '8X4R3', 'C4RB3'],
        30 => ['T3Se2', 'T3S3', 'T2Se3', 'T3Se3', 'C2R3', 'C3R2', 'C3R3', 'C3R4', 'C4R2', 'C4RB2', '8X4RB2'],
    ];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            -- La vigencia va por anexo: una norma puede cambiar los Anexos I y II y dejar el III como estaba.
            CREATE TABLE tarifario_referencial_mtc (
                id uuid PRIMARY KEY,
                norma_sustento varchar(60) NOT NULL,
                anexo smallint NOT NULL CHECK (anexo BETWEEN 1 AND 3),
                fecha_publicacion date NOT NULL,
                fecha_inicio_vigencia date NOT NULL,
                fecha_fin_vigencia date, -- último día en que rige; vacío si sigue vigente
                fuente_url varchar(300) NOT NULL,
                estado varchar(20) NOT NULL DEFAULT 'BORRADOR' CHECK (estado IN ('BORRADOR', 'VIGENTE', 'HISTORICO')),
                fecha_carga timestamptz NOT NULL DEFAULT now(),
                UNIQUE (norma_sustento, anexo),
                CHECK (fecha_fin_vigencia >= fecha_inicio_vigencia),
                CHECK (estado <> 'HISTORICO' OR fecha_fin_vigencia IS NOT NULL),
                -- Un mismo anexo no puede tener dos tablas vigentes el mismo día.
                EXCLUDE USING gist (int4range(anexo, anexo, '[]') WITH &&, daterange(fecha_inicio_vigencia, fecha_fin_vigencia, '[]') WITH &&) WHERE (estado <> 'BORRADOR')
            );
            CREATE TABLE configuracion_vehicular (
                tarifario_id uuid NOT NULL REFERENCES tarifario_referencial_mtc (id),
                codigo varchar(12) NOT NULL,
                carga_util_nominal_kg integer NOT NULL CHECK (carga_util_nominal_kg > 0),
                PRIMARY KEY (tarifario_id, codigo)
            );
            REVOKE ALL ON tarifario_referencial_mtc, configuracion_vehicular FROM nubecarga_app;
            GRANT SELECT ON tarifario_referencial_mtc, configuracion_vehicular TO nubecarga_app;
        SQL);

        $id = Str::ulid()->toRfc4122();
        DB::table('tarifario_referencial_mtc')->insert([
            'id' => $id, 'norma_sustento' => 'D.S. 020-2021-MTC', 'anexo' => 3, 'fecha_publicacion' => '2021-06-12', 'fecha_inicio_vigencia' => '2021-07-01',
            'fuente_url' => 'https://busquedas.elperuano.pe/dispositivo/NL/1962212-2', 'estado' => 'VIGENTE',
        ]);
        foreach (self::TONELADAS as $toneladas => $codigos) {
            // La norma escribe «8X4» y «8x4RB1»: aquí siempre va en mayúscula, igual que en las unidades.
            DB::table('configuracion_vehicular')->insert(array_map(fn (string $c) => ['tarifario_id' => $id, 'codigo' => $c, 'carga_util_nominal_kg' => $toneladas * 1000], $codigos));
        }
    }

    public function down(): void
    {
        DB::statement('DROP TABLE configuracion_vehicular, tarifario_referencial_mtc');
    }
};
