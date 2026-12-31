<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// La empresa traslada sus propios bienes (transporte privado): sin cliente ni flete, y con guía del remitente en vez de la del transportista (doc 12).
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE sucursal ADD COLUMN codigo_sunat char(4) CHECK (codigo_sunat ~ '^[0-9]{4}$'); -- establecimiento en la ficha RUC; 0000 es el domicilio fiscal
            ALTER TABLE viaje
                ALTER COLUMN cliente_id DROP NOT NULL,
                DROP CONSTRAINT viaje_remitente_check,
                DROP CONSTRAINT viaje_destinatario_check,
                DROP CONSTRAINT viaje_programado_completo,
                ADD COLUMN carga_propia boolean NOT NULL DEFAULT false,
                ADD COLUMN motivo_traslado char(2) CHECK (motivo_traslado IN ('01', '02', '04', '13')), -- catálogo 20 de SUNAT
                ADD COLUMN motivo_detalle varchar(100),
                ADD COLUMN proveedor_tipo_documento varchar(3), -- a quién se le compró
                ADD COLUMN proveedor_numero_documento varchar(20),
                ADD COLUMN proveedor_nombre varchar(200),
                ADD COLUMN origen_sucursal_id uuid, -- entre locales de la empresa
                ADD COLUMN destino_sucursal_id uuid,
                ADD FOREIGN KEY (tenant_id, origen_sucursal_id) REFERENCES sucursal (tenant_id, id),
                ADD FOREIGN KEY (tenant_id, destino_sucursal_id) REFERENCES sucursal (tenant_id, id),
                ADD CONSTRAINT viaje_remitente_check CHECK (remitente = 'EMPRESA' AND carga_propia OR remitente IN ('CLIENTE', 'OTRO') AND NOT carga_propia),
                ADD CONSTRAINT viaje_destinatario_check CHECK (destinatario = 'OTRO' OR destinatario = CASE WHEN carga_propia THEN 'EMPRESA' ELSE 'CLIENTE' END),
                ADD CONSTRAINT viaje_carga_propia CHECK (CASE WHEN carga_propia
                    THEN num_nonnulls(cliente_id, solicitud_id, flete_centimos, tercero_id) = 0 AND modalidad_servicio = 'PROPIO' AND recargos = '[]'
                    ELSE cliente_id IS NOT NULL AND num_nonnulls(motivo_traslado, motivo_detalle, origen_sucursal_id, destino_sucursal_id, proveedor_nombre) = 0 END),
                ADD CONSTRAINT viaje_motivo_detalle CHECK (motivo_detalle IS NULL OR motivo_traslado IS NOT DISTINCT FROM '13'),
                ADD CONSTRAINT viaje_proveedor CHECK (num_nonnulls(proveedor_tipo_documento, proveedor_numero_documento, proveedor_nombre) = 0
                    OR motivo_traslado IS NOT DISTINCT FROM '02' AND num_nonnulls(proveedor_tipo_documento, proveedor_numero_documento, proveedor_nombre) = 3
                        AND CASE proveedor_tipo_documento WHEN 'RUC' THEN proveedor_numero_documento ~ '^[0-9]{11}$' WHEN 'DNI' THEN proveedor_numero_documento ~ '^[0-9]{8}$' ELSE false END),
                ADD CONSTRAINT viaje_entre_locales CHECK (num_nonnulls(origen_sucursal_id, destino_sucursal_id) = 0 OR motivo_traslado IS NOT DISTINCT FROM '04' AND origen_sucursal_id IS DISTINCT FROM destino_sucursal_id),
                ADD CONSTRAINT viaje_motivo_y_destinatario CHECK (destinatario IS NULL OR motivo_traslado IS NULL OR motivo_traslado = '13' OR (destinatario = 'EMPRESA') = (motivo_traslado IN ('02', '04'))),
                ADD CONSTRAINT viaje_programado_completo CHECK (estado IN ('BORRADOR', 'ANULADO') OR (
                    num_nonnulls(configuracion, fecha_programada, fecha_fin_estimada, peso_canonico_kg, origen_direccion, destino_direccion) = 6
                    AND CASE WHEN carga_propia THEN motivo_traslado IS NOT NULL ELSE flete_centimos IS NOT NULL END
                    AND CASE modalidad_servicio
                        WHEN 'PROPIO' THEN num_nonnulls(vehiculo_id, conductor_id, carga_util_kg) = 3 AND peso_canonico_kg <= carga_util_kg
                        ELSE num_nonnulls(tercero_id, costo_tercero_centimos) = 2 END));
            -- Una sola en espera o aceptada por viaje, sea del remitente o del transportista.
            DROP INDEX guia_transportista_vigente;
            CREATE UNIQUE INDEX guia_vigente ON guia_remision (tenant_id, viaje_id) WHERE tipo <> 'POR_EVENTO' AND estado IN ('PENDIENTE_ENVIO', 'ACEPTADA');
        SQL);
    }

    /** Se detiene sin borrar nada si hay órdenes de carga propia: no caben en la forma anterior. */
    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE viaje NO FORCE ROW LEVEL SECURITY;
            DO $$ BEGIN
                IF EXISTS (SELECT 1 FROM viaje WHERE carga_propia) THEN
                    RAISE EXCEPTION 'Hay órdenes de carga propia: no se puede deshacer';
                END IF;
            END $$;
            DROP INDEX guia_vigente;
            CREATE UNIQUE INDEX guia_transportista_vigente ON guia_remision (tenant_id, viaje_id) WHERE tipo = 'TRANSPORTISTA' AND estado IN ('PENDIENTE_ENVIO', 'ACEPTADA');
            ALTER TABLE viaje
                DROP CONSTRAINT viaje_remitente_check, DROP CONSTRAINT viaje_destinatario_check, DROP CONSTRAINT viaje_programado_completo, DROP CONSTRAINT viaje_carga_propia,
                DROP COLUMN carga_propia, DROP COLUMN motivo_traslado, DROP COLUMN motivo_detalle, DROP COLUMN proveedor_tipo_documento, DROP COLUMN proveedor_numero_documento, DROP COLUMN proveedor_nombre, DROP COLUMN origen_sucursal_id, DROP COLUMN destino_sucursal_id,
                ALTER COLUMN cliente_id SET NOT NULL,
                ADD CONSTRAINT viaje_remitente_check CHECK (remitente IN ('CLIENTE', 'OTRO')),
                ADD CONSTRAINT viaje_destinatario_check CHECK (destinatario IN ('CLIENTE', 'OTRO')),
                ADD CONSTRAINT viaje_programado_completo CHECK (estado IN ('BORRADOR', 'ANULADO') OR (
                    num_nonnulls(configuracion, fecha_programada, fecha_fin_estimada, peso_canonico_kg, origen_direccion, destino_direccion, flete_centimos) = 7
                    AND CASE modalidad_servicio
                        WHEN 'PROPIO' THEN num_nonnulls(vehiculo_id, conductor_id, carga_util_kg) = 3 AND peso_canonico_kg <= carga_util_kg
                        ELSE num_nonnulls(tercero_id, costo_tercero_centimos) = 2 END));
            ALTER TABLE viaje FORCE ROW LEVEL SECURITY;
            ALTER TABLE sucursal DROP COLUMN codigo_sunat;
        SQL);
    }
};
