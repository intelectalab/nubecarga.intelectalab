<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Conductores (docs 05 y 45). La licencia y el SCTR van como documentos con archivo: ahí viven su número, categoría y vencimiento.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE conductor (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                nombres varchar(100) NOT NULL,
                apellidos varchar(100) NOT NULL,
                tipo_documento varchar(3) NOT NULL CHECK (tipo_documento IN ('DNI', 'CE')),
                numero_documento varchar(12) NOT NULL,
                telefono varchar(20),
                estado varchar(20) NOT NULL DEFAULT 'ACTIVO' CHECK (estado IN ('ACTIVO', 'INACTIVO')),
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                CHECK (numero_documento ~ CASE tipo_documento WHEN 'DNI' THEN '^[0-9]{8}$' ELSE '^[0-9A-Z]{8,12}$' END)
            );
            CREATE UNIQUE INDEX conductor_documento_unico ON conductor (tenant_id, tipo_documento, numero_documento) WHERE deleted_at IS NULL;
            CREATE INDEX conductor_por_nombre ON conductor (tenant_id, apellidos, nombres) WHERE deleted_at IS NULL;
            SELECT aislar_por_tenant('conductor');

            ALTER TABLE documento_adjunto
                DROP CONSTRAINT documento_adjunto_entidad_check,
                ADD CONSTRAINT documento_adjunto_entidad_check CHECK (entidad IN ('vehiculo', 'remolque', 'conductor')),
                ADD COLUMN conductor_id uuid GENERATED ALWAYS AS (CASE WHEN entidad = 'conductor' THEN entidad_id END) STORED,
                ADD COLUMN categoria varchar(10) CHECK (categoria IN ('A-IIb', 'A-IIIa', 'A-IIIb', 'A-IIIc')),
                ADD CONSTRAINT documento_adjunto_conductor_fk FOREIGN KEY (tenant_id, conductor_id) REFERENCES conductor (tenant_id, id),
                ADD CONSTRAINT categoria_solo_en_licencia CHECK ((tipo = 'LICENCIA') = (categoria IS NOT NULL)),
                ADD CONSTRAINT documento_de_su_titular CHECK ((entidad = 'conductor') = (tipo IN ('LICENCIA', 'SCTR')));
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            -- Sin empresa fijada, el bloqueo escondería estas filas incluso al dueño de la tabla.
            ALTER TABLE documento_adjunto NO FORCE ROW LEVEL SECURITY;
            DELETE FROM documento_adjunto WHERE entidad = 'conductor';
            ALTER TABLE documento_adjunto FORCE ROW LEVEL SECURITY;
            ALTER TABLE documento_adjunto
                DROP CONSTRAINT documento_de_su_titular,
                DROP COLUMN categoria CASCADE,
                DROP COLUMN conductor_id CASCADE,
                DROP CONSTRAINT documento_adjunto_entidad_check,
                ADD CONSTRAINT documento_adjunto_entidad_check CHECK (entidad IN ('vehiculo', 'remolque'));
            DROP TABLE conductor;
        SQL);
    }
};
