<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Cotizaciones, sus envíos por correo y los datos de la empresa que salen impresos (docs 05 y 11).
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            -- Una fila por empresa. El RUC y la razón social ya están en tenant.
            CREATE TABLE datos_documento (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL UNIQUE REFERENCES tenant (id),
                logo_s3 varchar(200), -- el archivo anterior se conserva: lo usan las cotizaciones ya emitidas
                direccion varchar(250),
                telefono varchar(40),
                correo varchar(254),
                condiciones varchar(2000), -- las habituales: se proponen en cada cotización nueva
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz
            );
            SELECT aislar_por_tenant('datos_documento');

            CREATE TABLE cotizacion (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                numero integer CHECK (numero > 0), -- correlativo de la empresa; se asigna al emitir
                estado varchar(12) NOT NULL DEFAULT 'BORRADOR' CHECK (estado IN ('BORRADOR', 'EMITIDA', 'ACEPTADA', 'RECHAZADA')), -- vencida sale de la fecha
                sucursal_id uuid, -- vacía: de toda la empresa
                cliente_id uuid NOT NULL,
                ruta_id uuid NOT NULL,
                unidad varchar(12) NOT NULL,
                tipo_carga varchar(20) NOT NULL REFERENCES tipo_carga (codigo),
                peso_kg integer CHECK (peso_kg BETWEEN 1 AND 100000), -- se escribe en toneladas con tres decimales: en kilos es exacto
                peso_unidad varchar(3) NOT NULL DEFAULT 'T' CHECK (peso_unidad = 'T'), -- unidad en que se declaró
                cantidad integer CHECK (cantidad BETWEEN 1 AND 100000), -- paletas o bultos, si se cobra así
                detalle_carga varchar(300),
                vuelve_vacio boolean NOT NULL DEFAULT false,
                condiciones varchar(2000),
                valida_hasta date NOT NULL, -- último día en que vale
                -- La cuenta del día en que se guardó. Al emitir queda fija aunque después cambie la tarifa.
                km integer NOT NULL,
                tarifa_id uuid, -- vacía: precio escrito a mano
                flete_centimos bigint NOT NULL CHECK (flete_centimos > 0), -- sin IGV
                recargos jsonb NOT NULL DEFAULT '[]',
                subtotal_centimos bigint NOT NULL,
                porcentaje_igv smallint NOT NULL,
                igv_centimos bigint NOT NULL,
                total_centimos bigint NOT NULL,
                moneda char(3) NOT NULL DEFAULT 'PEN' CHECK (moneda = 'PEN'),
                -- Solo para la empresa: nunca salen en el documento ni en el correo.
                costo_centimos bigint,
                motivo_bajo_costo varchar(300),
                documento jsonb, -- lo que recibió el cliente, tal como se emitió
                creada_por uuid NOT NULL,
                emitida_por uuid,
                emitida_en timestamptz,
                enviada_en timestamptz,
                respondida_por uuid,
                respondida_en timestamptz,
                motivo_rechazo varchar(20) CHECK (motivo_rechazo IN ('PRECIO', 'PLAZO', 'ELIGIO_A_OTRO', 'YA_NO_VIAJA', 'OTRO')),
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                UNIQUE (tenant_id, numero),
                FOREIGN KEY (tenant_id, sucursal_id) REFERENCES sucursal (tenant_id, id),
                FOREIGN KEY (tenant_id, cliente_id) REFERENCES cliente (tenant_id, id),
                FOREIGN KEY (tenant_id, ruta_id) REFERENCES ruta (tenant_id, id),
                FOREIGN KEY (tenant_id, tarifa_id) REFERENCES tarifa (tenant_id, id),
                FOREIGN KEY (tenant_id, creada_por) REFERENCES usuario (tenant_id, id),
                FOREIGN KEY (tenant_id, emitida_por) REFERENCES usuario (tenant_id, id),
                FOREIGN KEY (tenant_id, respondida_por) REFERENCES usuario (tenant_id, id),
                CHECK (subtotal_centimos >= flete_centimos AND total_centimos = subtotal_centimos + igv_centimos),
                CHECK (CASE WHEN estado = 'BORRADOR' THEN num_nonnulls(numero, documento, emitida_por, emitida_en, enviada_en) = 0
                    ELSE num_nonnulls(numero, documento, emitida_por, emitida_en) = 4 AND deleted_at IS NULL END),
                CHECK (num_nonnulls(respondida_por, respondida_en) = CASE WHEN estado IN ('ACEPTADA', 'RECHAZADA') THEN 2 ELSE 0 END),
                CHECK ((estado = 'RECHAZADA') = (motivo_rechazo IS NOT NULL))
            );
            CREATE INDEX cotizacion_por_fecha ON cotizacion (tenant_id, emitida_en DESC);
            CREATE INDEX cotizacion_por_cliente ON cotizacion (tenant_id, cliente_id);
            SELECT aislar_por_tenant('cotizacion');

            -- Ni la aplicación puede cambiar una cotización emitida: solo marcar que se envió y qué respondió el cliente.
            CREATE OR REPLACE FUNCTION cotizacion_emitida_no_cambia() RETURNS trigger
                LANGUAGE plpgsql SET search_path = pg_catalog
                AS $$
                DECLARE libres text[] := ARRAY['estado', 'enviada_en', 'respondida_por', 'respondida_en', 'motivo_rechazo', 'updated_at'];
                BEGIN
                    IF OLD.estado <> 'BORRADOR' AND (to_jsonb(OLD) - libres <> to_jsonb(NEW) - libres
                        OR (OLD.estado <> 'EMITIDA' AND (OLD.estado, OLD.respondida_en, OLD.motivo_rechazo) IS DISTINCT FROM (NEW.estado, NEW.respondida_en, NEW.motivo_rechazo))) THEN
                        RAISE EXCEPTION 'Una cotización emitida no se cambia' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END
                $$;
            CREATE TRIGGER cotizacion_emitida_no_cambia BEFORE UPDATE ON cotizacion FOR EACH ROW EXECUTE FUNCTION cotizacion_emitida_no_cambia();

            CREATE TABLE cotizacion_envio (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                cotizacion_id uuid NOT NULL,
                para varchar(254) NOT NULL,
                copia varchar(254),
                mensaje varchar(2000) NOT NULL,
                estado varchar(12) NOT NULL DEFAULT 'EN_COLA' CHECK (estado IN ('EN_COLA', 'ENVIADO', 'FALLIDO')),
                enviado_por uuid NOT NULL,
                enviado_en timestamptz,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                FOREIGN KEY (tenant_id, cotizacion_id) REFERENCES cotizacion (tenant_id, id),
                FOREIGN KEY (tenant_id, enviado_por) REFERENCES usuario (tenant_id, id),
                CHECK ((estado = 'ENVIADO') = (enviado_en IS NOT NULL))
            );
            CREATE INDEX cotizacion_envio_por_cotizacion ON cotizacion_envio (tenant_id, cotizacion_id);
            SELECT aislar_por_tenant('cotizacion_envio');
            REVOKE UPDATE ON cotizacion_envio FROM nubecarga_app;
            GRANT UPDATE (estado, enviado_en, updated_at) ON cotizacion_envio TO nubecarga_app;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE cotizacion_envio, cotizacion, datos_documento; DROP FUNCTION cotizacion_emitida_no_cambia();');
    }
};
