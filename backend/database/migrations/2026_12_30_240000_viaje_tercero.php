<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Viajes que ejecuta otro transportista (docs 05, 07 y 43). Su documentación, adelantos y liquidación llegan con ese módulo.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE tercero_transportista (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                ruc char(11) NOT NULL CHECK (ruc ~ '^[0-9]{11}$'),
                razon_social varchar(200) NOT NULL,
                contacto_nombre varchar(120),
                contacto_telefono varchar(20),
                contacto_email varchar(254),
                estado varchar(8) NOT NULL DEFAULT 'ACTIVO' CHECK (estado IN ('ACTIVO', 'INACTIVO')),
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id)
            );
            -- También cuenta a los inactivos: se reactivan, no se registran otra vez.
            CREATE UNIQUE INDEX tercero_ruc_unico ON tercero_transportista (tenant_id, ruc) WHERE deleted_at IS NULL;
            SELECT aislar_por_tenant('tercero_transportista');

            ALTER TABLE viaje
                ADD COLUMN modalidad_servicio varchar(12) NOT NULL DEFAULT 'PROPIO' CHECK (modalidad_servicio IN ('PROPIO', 'TERCERIZADO')), -- un tercerizado no suma al costo por km propio
                ADD COLUMN tercero_id uuid,
                ADD COLUMN costo_tercero_centimos bigint CHECK (costo_tercero_centimos > 0), -- lo pactado con él, sin IGV
                ADD COLUMN comprobante_tercero varchar(13) CHECK (comprobante_tercero ~ '^[A-Z0-9]{4}-[0-9]{1,8}$'),
                ADD FOREIGN KEY (tenant_id, tercero_id) REFERENCES tercero_transportista (tenant_id, id),
                ADD CONSTRAINT viaje_propio_o_tercero CHECK (CASE modalidad_servicio
                    WHEN 'PROPIO' THEN num_nonnulls(tercero_id, costo_tercero_centimos, comprobante_tercero) = 0
                    ELSE num_nonnulls(vehiculo_id, remolque_id, conductor_id, carga_util_kg) = 0 AND NOT vuelve_vacio END),
                DROP CONSTRAINT viaje_programado_completo,
                ADD CONSTRAINT viaje_programado_completo CHECK (estado IN ('BORRADOR', 'ANULADO') OR (
                    num_nonnulls(configuracion, fecha_programada, fecha_fin_estimada, peso_canonico_kg, origen_direccion, destino_direccion, flete_centimos) = 7
                    AND CASE modalidad_servicio
                        WHEN 'PROPIO' THEN num_nonnulls(vehiculo_id, conductor_id, carga_util_kg) = 3 AND peso_canonico_kg <= carga_util_kg
                        ELSE num_nonnulls(tercero_id, costo_tercero_centimos) = 2 END));
            CREATE INDEX viaje_por_tercero ON viaje (tenant_id, tercero_id) WHERE tercero_id IS NOT NULL;

            -- En un viaje de un tercero no hay unidad ni conductor propios.
            ALTER TABLE incidencia ALTER COLUMN vehiculo_id DROP NOT NULL, ALTER COLUMN conductor_id DROP NOT NULL, ADD CONSTRAINT incidencia_de_quien CHECK ((vehiculo_id IS NULL) = (conductor_id IS NULL));
        SQL);
    }

    /** Si ya hay viajes de terceros programados, se detiene sin cambiar nada: sin sus datos quedarían incompletos. */
    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE incidencia DROP CONSTRAINT incidencia_de_quien, ALTER COLUMN vehiculo_id SET NOT NULL, ALTER COLUMN conductor_id SET NOT NULL;
            ALTER TABLE viaje
                DROP CONSTRAINT viaje_propio_o_tercero,
                DROP CONSTRAINT viaje_programado_completo,
                DROP COLUMN modalidad_servicio, DROP COLUMN tercero_id, DROP COLUMN costo_tercero_centimos, DROP COLUMN comprobante_tercero,
                ADD CONSTRAINT viaje_programado_completo CHECK (estado IN ('BORRADOR', 'ANULADO') OR (
                    num_nonnulls(vehiculo_id, conductor_id, configuracion, carga_util_kg, fecha_programada, fecha_fin_estimada, peso_canonico_kg, origen_direccion, destino_direccion, flete_centimos) = 10
                    AND peso_canonico_kg <= carga_util_kg));
            DROP TABLE tercero_transportista;
        SQL);
    }
};
