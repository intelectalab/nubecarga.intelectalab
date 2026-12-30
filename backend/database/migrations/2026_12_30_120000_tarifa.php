<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Tarifas y convenios (docs 05, 11 y 19). Una tarifa no se edita: se cierra su vigencia y se crea otra.
// El convenio del doc 11 es la misma tarifa con un cliente: así un solo control de fechas vale para los dos.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            -- Permite que el control de fechas compare también la ruta, el cliente y la unidad.
            CREATE EXTENSION IF NOT EXISTS btree_gist;

            CREATE TABLE tipo_carga (codigo varchar(20) PRIMARY KEY, nombre varchar(40) NOT NULL, orden smallint NOT NULL);
            INSERT INTO tipo_carga (codigo, nombre, orden) VALUES
                ('GENERAL', 'General', 1), ('GRANEL_SOLIDO', 'Granel sólido', 2), ('GRANEL_LIQUIDO', 'Granel líquido', 3),
                ('CONTENEDOR_LLENO', 'Contenedor lleno', 4), ('CONTENEDOR_VACIO', 'Contenedor vacío', 5),
                ('PELIGROSA', 'Peligrosa', 6), ('REFRIGERADA', 'Refrigerada', 7), ('SOBREDIMENSIONADA', 'Sobredimensionada', 8);
            REVOKE ALL ON tipo_carga FROM nubecarga_app;
            GRANT SELECT ON tipo_carga TO nubecarga_app;

            CREATE TABLE tarifa (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                ruta_id uuid NOT NULL,
                cliente_id uuid, -- vacío: tarifa general. Con cliente es un convenio
                unidad varchar(12) NOT NULL, -- combinación completa del Anexo III: T3S3, C2
                tipo_carga varchar(20) REFERENCES tipo_carga (codigo), -- vacío: cualquier carga
                modelo varchar(12) NOT NULL CHECK (modelo IN ('VIAJE', 'TONELADA', 'KILOMETRO', 'PALETA', 'BULTO')),
                precio_centimos integer NOT NULL CHECK (precio_centimos BETWEEN 1 AND 100000000), -- sin IGV
                moneda char(3) NOT NULL DEFAULT 'PEN' CHECK (moneda = 'PEN'),
                vigencia_desde date NOT NULL,
                vigencia_hasta date, -- último día en que rige
                -- A la que cerró al empezar y hasta cuándo iba a regir: si esta se anula, aquella sigue.
                reemplaza_id uuid,
                reemplaza_hasta date,
                creada_por uuid NOT NULL,
                anulada_en timestamptz,
                anulada_por uuid,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                FOREIGN KEY (tenant_id, ruta_id) REFERENCES ruta (tenant_id, id),
                FOREIGN KEY (tenant_id, cliente_id) REFERENCES cliente (tenant_id, id),
                FOREIGN KEY (tenant_id, reemplaza_id) REFERENCES tarifa (tenant_id, id),
                FOREIGN KEY (tenant_id, creada_por) REFERENCES usuario (tenant_id, id),
                FOREIGN KEY (tenant_id, anulada_por) REFERENCES usuario (tenant_id, id),
                CHECK (vigencia_hasta >= vigencia_desde),
                CHECK ((anulada_en IS NULL) = (anulada_por IS NULL)),
                -- Para lo mismo rige una sola tarifa cada día, aunque dos personas guarden a la vez.
                CONSTRAINT tarifa_una_a_la_vez EXCLUDE USING gist (
                    tenant_id WITH =,
                    ruta_id WITH =,
                    coalesce(cliente_id, '00000000-0000-0000-0000-000000000000'::uuid) WITH =,
                    (unidad::text) WITH =,
                    (coalesce(tipo_carga, '')::text) WITH =,
                    daterange(vigencia_desde, vigencia_hasta, '[]') WITH &&
                ) WHERE (anulada_en IS NULL AND deleted_at IS NULL)
            );
            CREATE INDEX tarifa_por_ruta ON tarifa (tenant_id, ruta_id, unidad, vigencia_desde);
            CREATE INDEX tarifa_por_cliente ON tarifa (tenant_id, cliente_id) WHERE cliente_id IS NOT NULL;
            SELECT aislar_por_tenant('tarifa');

            -- Ni la aplicación puede cambiar un precio ya registrado: solo cerrar la vigencia o anular.
            REVOKE UPDATE ON tarifa FROM nubecarga_app;
            GRANT UPDATE (vigencia_hasta, anulada_en, anulada_por, updated_at) ON tarifa TO nubecarga_app;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE tarifa, tipo_carga; DROP EXTENSION btree_gist;');
    }
};
