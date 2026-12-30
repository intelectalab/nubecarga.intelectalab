<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Recargos, costo por kilómetro y tarifas por kilómetro para cualquier ruta (doc 11). Como las tarifas: no se editan, se cierran y se crea otro.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            -- Sin ruta rige para cualquiera, y entonces solo puede cobrarse por kilómetro.
            ALTER TABLE tarifa ALTER COLUMN ruta_id DROP NOT NULL,
                ADD CONSTRAINT tarifa_sin_ruta_por_km CHECK (ruta_id IS NOT NULL OR modelo = 'KILOMETRO'),
                DROP CONSTRAINT tarifa_una_a_la_vez,
                ADD CONSTRAINT tarifa_una_a_la_vez EXCLUDE USING gist (
                    tenant_id WITH =,
                    coalesce(ruta_id, '00000000-0000-0000-0000-000000000000'::uuid) WITH =,
                    coalesce(cliente_id, '00000000-0000-0000-0000-000000000000'::uuid) WITH =,
                    (unidad::text) WITH =,
                    (coalesce(tipo_carga, '')::text) WITH =,
                    daterange(vigencia_desde, vigencia_hasta, '[]') WITH &&
                ) WHERE (anulada_en IS NULL AND deleted_at IS NULL);

            -- Con tipo de carga, el recargo se propone solo al elegir esa carga.
            CREATE TABLE tipo_recargo (codigo varchar(20) PRIMARY KEY, nombre varchar(40) NOT NULL, tipo_carga varchar(20) REFERENCES tipo_carga (codigo), orden smallint NOT NULL);
            INSERT INTO tipo_recargo (codigo, nombre, tipo_carga, orden) VALUES
                ('PELIGROSA', 'Carga peligrosa', 'PELIGROSA', 1), ('SOBREDIMENSIONADA', 'Carga sobredimensionada', 'SOBREDIMENSIONADA', 2),
                ('NOCTURNO', 'Horario nocturno', NULL, 3), ('DIFICIL_ACCESO', 'Zona de difícil acceso', NULL, 4),
                ('RETORNO_VACIO', 'Retorno vacío', NULL, 5), ('ESPERA', 'Espera o estadía', NULL, 6);
            REVOKE ALL ON tipo_recargo FROM nubecarga_app;
            GRANT SELECT ON tipo_recargo TO nubecarga_app;

            CREATE TABLE recargo (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                tipo varchar(20) NOT NULL REFERENCES tipo_recargo (codigo),
                forma varchar(12) NOT NULL CHECK (forma IN ('FIJO', 'HORA', 'PORCENTAJE')),
                precio_centimos integer CHECK (precio_centimos BETWEEN 1 AND 100000000), -- sin IGV
                porcentaje_centesimos integer CHECK (porcentaje_centesimos BETWEEN 1 AND 10000), -- 15.5 % es 1550
                moneda char(3) NOT NULL DEFAULT 'PEN' CHECK (moneda = 'PEN'),
                vigencia_desde date NOT NULL,
                vigencia_hasta date,
                reemplaza_id uuid,
                reemplaza_hasta date,
                creada_por uuid NOT NULL,
                anulada_en timestamptz,
                anulada_por uuid,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                FOREIGN KEY (tenant_id, reemplaza_id) REFERENCES recargo (tenant_id, id),
                FOREIGN KEY (tenant_id, creada_por) REFERENCES usuario (tenant_id, id),
                FOREIGN KEY (tenant_id, anulada_por) REFERENCES usuario (tenant_id, id),
                CHECK (vigencia_hasta >= vigencia_desde),
                CHECK ((anulada_en IS NULL) = (anulada_por IS NULL)),
                CHECK ((forma = 'PORCENTAJE') = (porcentaje_centesimos IS NOT NULL)),
                CHECK ((forma = 'PORCENTAJE') = (precio_centimos IS NULL)),
                CONSTRAINT recargo_uno_a_la_vez EXCLUDE USING gist (
                    tenant_id WITH =, (tipo::text) WITH =, daterange(vigencia_desde, vigencia_hasta, '[]') WITH &&
                ) WHERE (anulada_en IS NULL AND deleted_at IS NULL)
            );
            CREATE INDEX recargo_por_tipo ON recargo (tenant_id, tipo, vigencia_desde);
            SELECT aislar_por_tenant('recargo');
            REVOKE UPDATE ON recargo FROM nubecarga_app;
            GRANT UPDATE (vigencia_hasta, anulada_en, anulada_por, updated_at) ON recargo TO nubecarga_app;

            CREATE TABLE costo_km (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                unidad varchar(12) NOT NULL, -- combinación completa del Anexo III, como en tarifa
                precio_centimos integer NOT NULL CHECK (precio_centimos BETWEEN 1 AND 100000), -- costo completo de un kilómetro
                moneda char(3) NOT NULL DEFAULT 'PEN' CHECK (moneda = 'PEN'),
                vigencia_desde date NOT NULL,
                vigencia_hasta date,
                reemplaza_id uuid,
                reemplaza_hasta date,
                creada_por uuid NOT NULL,
                anulada_en timestamptz,
                anulada_por uuid,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                FOREIGN KEY (tenant_id, reemplaza_id) REFERENCES costo_km (tenant_id, id),
                FOREIGN KEY (tenant_id, creada_por) REFERENCES usuario (tenant_id, id),
                FOREIGN KEY (tenant_id, anulada_por) REFERENCES usuario (tenant_id, id),
                CHECK (vigencia_hasta >= vigencia_desde),
                CHECK ((anulada_en IS NULL) = (anulada_por IS NULL)),
                CONSTRAINT costo_km_uno_a_la_vez EXCLUDE USING gist (
                    tenant_id WITH =, (unidad::text) WITH =, daterange(vigencia_desde, vigencia_hasta, '[]') WITH &&
                ) WHERE (anulada_en IS NULL AND deleted_at IS NULL)
            );
            CREATE INDEX costo_km_por_unidad ON costo_km (tenant_id, unidad, vigencia_desde);
            SELECT aislar_por_tenant('costo_km');
            REVOKE UPDATE ON costo_km FROM nubecarga_app;
            GRANT UPDATE (vigencia_hasta, anulada_en, anulada_por, updated_at) ON costo_km TO nubecarga_app;
        SQL);
    }

    /** Si ya hay tarifas para cualquier ruta, se detiene sin borrar nada: antes no se podían guardar. */
    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE tarifa ALTER COLUMN ruta_id SET NOT NULL,
                DROP CONSTRAINT tarifa_sin_ruta_por_km,
                DROP CONSTRAINT tarifa_una_a_la_vez,
                ADD CONSTRAINT tarifa_una_a_la_vez EXCLUDE USING gist (
                    tenant_id WITH =,
                    ruta_id WITH =,
                    coalesce(cliente_id, '00000000-0000-0000-0000-000000000000'::uuid) WITH =,
                    (unidad::text) WITH =,
                    (coalesce(tipo_carga, '')::text) WITH =,
                    daterange(vigencia_desde, vigencia_hasta, '[]') WITH &&
                ) WHERE (anulada_en IS NULL AND deleted_at IS NULL);
            DROP TABLE costo_km, recargo, tipo_recargo;
        SQL);
    }
};
