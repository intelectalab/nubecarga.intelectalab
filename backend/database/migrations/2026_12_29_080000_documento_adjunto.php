<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Documentos con archivo y vencimiento (docs 05, 06 y 41). Al renovar, el anterior se archiva: nunca se borra.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE documento_adjunto (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                entidad varchar(20) NOT NULL CHECK (entidad IN ('vehiculo', 'remolque')),
                entidad_id uuid NOT NULL,
                -- Para que la base compruebe que la unidad existe y es de la misma empresa.
                vehiculo_id uuid GENERATED ALWAYS AS (CASE WHEN entidad = 'vehiculo' THEN entidad_id END) STORED,
                remolque_id uuid GENERATED ALWAYS AS (CASE WHEN entidad = 'remolque' THEN entidad_id END) STORED,
                tipo varchar(30) NOT NULL,
                numero varchar(60) NOT NULL,
                fecha_emision date,
                fecha_vencimiento date,
                nombre_archivo varchar(150) NOT NULL,
                ruta_s3 varchar(200) NOT NULL UNIQUE,
                tipo_mime varchar(40) NOT NULL CHECK (tipo_mime IN ('application/pdf', 'image/jpeg', 'image/png')),
                tamano_bytes integer NOT NULL CHECK (tamano_bytes > 0),
                huella_sha256 char(64) NOT NULL,
                subido_por uuid NOT NULL,
                archivado_en timestamptz,
                archivado_motivo varchar(20) CHECK (archivado_motivo IN ('RENOVADO', 'RETIRADO')),
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                FOREIGN KEY (tenant_id, vehiculo_id) REFERENCES vehiculo (tenant_id, id),
                FOREIGN KEY (tenant_id, remolque_id) REFERENCES remolque (tenant_id, id),
                FOREIGN KEY (tenant_id, subido_por) REFERENCES usuario (tenant_id, id),
                CHECK (fecha_vencimiento > fecha_emision),
                CHECK ((archivado_en IS NULL) = (archivado_motivo IS NULL))
            );
            -- Uno solo en uso por unidad y tipo.
            CREATE UNIQUE INDEX documento_en_uso ON documento_adjunto (tenant_id, entidad_id, tipo) WHERE archivado_en IS NULL AND deleted_at IS NULL;
            CREATE INDEX documento_por_vencer ON documento_adjunto (tenant_id, fecha_vencimiento) WHERE archivado_en IS NULL AND deleted_at IS NULL;
            SELECT aislar_por_tenant('documento_adjunto');
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE documento_adjunto');
    }
};
