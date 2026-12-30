<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Dadores de carga de cada empresa (doc 05).
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE cliente (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                tipo_documento varchar(3) NOT NULL CHECK (tipo_documento IN ('RUC', 'DNI')),
                numero_documento varchar(11) NOT NULL,
                razon_social varchar(200) NOT NULL,
                direccion varchar(250),
                ubigeo char(6) REFERENCES ubigeo (codigo),
                contacto_nombre varchar(120),
                contacto_telefono varchar(20),
                contacto_email varchar(254),
                condicion_pago_dias smallint NOT NULL CHECK (condicion_pago_dias BETWEEN 0 AND 365), -- 0 es al contado
                estado varchar(20) NOT NULL DEFAULT 'ACTIVO' CHECK (estado IN ('ACTIVO', 'INACTIVO')),
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                CHECK (numero_documento ~ CASE tipo_documento WHEN 'RUC' THEN '^[0-9]{11}$' ELSE '^[0-9]{8}$' END)
            );
            -- También cuenta a los inactivos: se reactivan, no se registran otra vez, para no partir su historial.
            CREATE UNIQUE INDEX cliente_documento_unico ON cliente (tenant_id, tipo_documento, numero_documento) WHERE deleted_at IS NULL;
            CREATE INDEX cliente_por_nombre ON cliente (tenant_id, razon_social) WHERE deleted_at IS NULL;
            SELECT aislar_por_tenant('cliente');
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE cliente');
    }
};
