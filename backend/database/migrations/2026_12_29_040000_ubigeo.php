<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Distritos del Perú con el código del INEI, el que exige SUNAT en la guía de remisión (doc 48).
// Es del producto, igual para todas las empresas: la app solo lo lee y no lleva tenant_id.
// Fuente: INEI, Directorio Nacional de Municipalidades, actualizado al 03/12/2026. Solo códigos y nombres.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE ubigeo (
                codigo char(6) PRIMARY KEY CHECK (codigo ~ '^[0-9]{6}$'),
                departamento varchar(60) NOT NULL,
                provincia varchar(80) NOT NULL,
                distrito varchar(120) NOT NULL,
                actualizado_al date NOT NULL, -- fecha de la lista del INEI de la que salió
                vigente_hasta date -- un distrito que deja de existir se conserva para lo ya registrado
            );
            REVOKE INSERT, UPDATE ON ubigeo FROM nubecarga_app;
        SQL);

        $archivo = new SplFileObject(database_path('datos/ubigeo-inei-2026-12-03.csv'));
        $archivo->setFlags(SplFileObject::READ_CSV | SplFileObject::READ_AHEAD | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);
        $archivo->setCsvControl(',', '"', '');
        $filas = [];
        foreach ($archivo as $n => $fila) {
            if ($n > 0) {
                $filas[] = array_combine(['codigo', 'departamento', 'provincia', 'distrito'], $fila) + ['actualizado_al' => '2026-12-03'];
            }
        }
        foreach (array_chunk($filas, 500) as $grupo) {
            DB::table('ubigeo')->insert($grupo);
        }
    }

    public function down(): void
    {
        DB::statement('DROP TABLE ubigeo');
    }
};
