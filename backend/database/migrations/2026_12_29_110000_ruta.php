<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Rutas de cada empresa (docs 05, 06 y 48). El tramo del Anexo II y el corredor se agregan con la tabla oficial del MTC.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE ruta (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                nombre varchar(120) NOT NULL,
                origen_ubigeo char(6) NOT NULL REFERENCES ubigeo (codigo),
                destino_ubigeo char(6) NOT NULL REFERENCES ubigeo (codigo),
                -- Distancia de carretera que declara la empresa. No es el kilómetro virtual de la norma: nunca se usa para la detracción.
                km_reales integer NOT NULL CHECK (km_reales BETWEEN 1 AND 5000),
                estado varchar(20) NOT NULL DEFAULT 'ACTIVO' CHECK (estado IN ('ACTIVO', 'INACTIVO')),
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id)
            );
            -- «Ruta del Sur» y «ruta del súr» son la misma. También cuenta a las inactivas: se reactivan, no se registran otra vez.
            CREATE UNIQUE INDEX ruta_nombre_unico ON ruta (tenant_id, translate(lower(nombre), 'áéíóúüñ', 'aeiouun')) WHERE deleted_at IS NULL;
            CREATE INDEX ruta_por_origen_y_destino ON ruta (tenant_id, origen_ubigeo, destino_ubigeo) WHERE deleted_at IS NULL;
            SELECT aislar_por_tenant('ruta');
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE ruta');
    }
};
