<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Guías de remisión (docs 05 y 12) y lo que la orden todavía no guardaba para armarlas.
// Los documentos relacionados llegan con la guía por evento y la del remitente.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE viaje
                ADD COLUMN remitente varchar(8) NOT NULL DEFAULT 'CLIENTE' CHECK (remitente IN ('CLIENTE', 'OTRO')), -- quién envía la carga
                ADD COLUMN remitente_tipo_documento varchar(3),
                ADD COLUMN remitente_numero_documento varchar(11),
                ADD COLUMN remitente_nombre varchar(200),
                ADD COLUMN destinatario varchar(8) CHECK (destinatario IN ('CLIENTE', 'OTRO')), -- quién la recibe; vacío mientras no se sabe
                ADD COLUMN destinatario_tipo_documento varchar(3),
                ADD COLUMN destinatario_numero_documento varchar(11),
                ADD COLUMN destinatario_nombre varchar(200),
                ADD COLUMN bultos integer CHECK (bultos BETWEEN 1 AND 100000),
                ADD CONSTRAINT viaje_remitente_completo CHECK (num_nonnulls(remitente_tipo_documento, remitente_numero_documento, remitente_nombre) = CASE WHEN remitente = 'OTRO' THEN 3 ELSE 0 END),
                ADD CONSTRAINT viaje_destinatario_completo CHECK (num_nonnulls(destinatario_tipo_documento, destinatario_numero_documento, destinatario_nombre) = CASE WHEN destinatario = 'OTRO' THEN 3 ELSE 0 END),
                ADD CONSTRAINT viaje_remitente_documento CHECK (remitente_numero_documento ~ CASE remitente_tipo_documento WHEN 'RUC' THEN '^[0-9]{11}$' WHEN 'DNI' THEN '^[0-9]{8}$' ELSE '^$' END),
                ADD CONSTRAINT viaje_destinatario_documento CHECK (destinatario_numero_documento ~ CASE destinatario_tipo_documento WHEN 'RUC' THEN '^[0-9]{11}$' WHEN 'DNI' THEN '^[0-9]{8}$' ELSE '^$' END);

            CREATE TABLE guia_remision (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                viaje_id uuid NOT NULL,
                tipo varchar(13) NOT NULL CHECK (tipo IN ('REMITENTE', 'TRANSPORTISTA', 'POR_EVENTO')),
                estado varchar(16) NOT NULL DEFAULT 'PENDIENTE_ENVIO' CHECK (estado IN ('BORRADOR', 'PENDIENTE_ENVIO', 'ACEPTADA', 'RECHAZADA', 'ANULADA')),
                prueba boolean NOT NULL, -- salió de un emisor simulado: no tiene ninguna validez
                respuesta_de_prueba varchar(12) CHECK (respuesta_de_prueba IN ('ACEPTA', 'RECHAZA', 'NO_RESPONDE')),
                clave uuid NOT NULL, -- la misma clave devuelve la misma guía: no se emite dos veces
                contenido jsonb NOT NULL, -- lo que se revisó y se envió
                fecha_inicio_traslado timestamptz NOT NULL,
                emisor_id varchar(100), -- con qué la identifica GestorPro360
                -- La numeración la pone el emisor, nunca NubeCarga.
                serie char(4) CHECK (serie ~ '^[A-Z0-9]{4}$'),
                numero integer CHECK (numero BETWEEN 1 AND 99999999),
                fecha_emision timestamptz NOT NULL,
                emitida_por uuid NOT NULL,
                intentos integer NOT NULL DEFAULT 0 CHECK (intentos >= 0),
                ultimo_intento_en timestamptz,
                respondida_en timestamptz,
                codigo_respuesta_sunat varchar(20),
                mensaje_sunat varchar(1000),
                ruta_xml varchar(200),
                ruta_cdr varchar(200),
                motivo_anulacion varchar(300),
                anulada_por uuid,
                anulada_en timestamptz,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                UNIQUE (tenant_id, clave),
                UNIQUE (tenant_id, prueba, tipo, serie, numero),
                FOREIGN KEY (tenant_id, viaje_id) REFERENCES viaje (tenant_id, id),
                FOREIGN KEY (tenant_id, emitida_por) REFERENCES usuario (tenant_id, id),
                FOREIGN KEY (tenant_id, anulada_por) REFERENCES usuario (tenant_id, id),
                CHECK ((serie IS NULL) = (numero IS NULL)),
                CHECK (estado <> 'ACEPTADA' OR num_nonnulls(serie, numero, respondida_en) = 3),
                CHECK (estado <> 'RECHAZADA' OR num_nonnulls(codigo_respuesta_sunat, mensaje_sunat, respondida_en) = 3),
                CHECK (respuesta_de_prueba IS NULL OR prueba),
                CHECK (num_nonnulls(motivo_anulacion, anulada_por, anulada_en) = CASE WHEN estado = 'ANULADA' THEN 3 ELSE 0 END),
                CHECK (deleted_at IS NULL)
            );
            -- Una sola en espera o aceptada por viaje, aunque dos personas emitan a la vez.
            CREATE UNIQUE INDEX guia_transportista_vigente ON guia_remision (tenant_id, viaje_id) WHERE tipo = 'TRANSPORTISTA' AND estado IN ('PENDIENTE_ENVIO', 'ACEPTADA');
            CREATE INDEX guia_por_viaje ON guia_remision (tenant_id, viaje_id, fecha_emision DESC);
            SELECT aislar_por_tenant('guia_remision');

            CREATE OR REPLACE FUNCTION guia_emitida_no_cambia() RETURNS trigger
                LANGUAGE plpgsql SET search_path = pg_catalog
                AS $$
                DECLARE
                    libres text[] := ARRAY['estado', 'motivo_anulacion', 'anulada_por', 'anulada_en', 'updated_at'];
                    del_envio text[] := ARRAY['emisor_id', 'serie', 'numero', 'intentos', 'ultimo_intento_en', 'respondida_en', 'codigo_respuesta_sunat', 'mensaje_sunat', 'ruta_xml', 'ruta_cdr'];
                BEGIN
                    IF TG_OP = 'DELETE' THEN
                        RAISE EXCEPTION 'Una guía emitida no se borra' USING ERRCODE = 'check_violation';
                    END IF;
                    IF OLD.estado = 'PENDIENTE_ENVIO' THEN
                        libres := libres || del_envio;
                    END IF;
                    IF to_jsonb(OLD) - libres <> to_jsonb(NEW) - libres
                        OR (OLD.estado IN ('RECHAZADA', 'ANULADA') AND to_jsonb(OLD) - 'updated_at' <> to_jsonb(NEW) - 'updated_at')
                        OR (OLD.estado = 'ACEPTADA' AND NEW.estado NOT IN ('ACEPTADA', 'ANULADA')) THEN
                        RAISE EXCEPTION 'Una guía emitida no se cambia' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END
                $$;
            CREATE TRIGGER guia_emitida_no_cambia BEFORE UPDATE OR DELETE ON guia_remision FOR EACH ROW EXECUTE FUNCTION guia_emitida_no_cambia();
        SQL);
    }

    /** Se detiene sin borrar nada si hay guías que no son de prueba: perderlas es un problema legal. */
    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE guia_remision NO FORCE ROW LEVEL SECURITY;
            DO $$ BEGIN
                IF EXISTS (SELECT 1 FROM guia_remision WHERE NOT prueba) THEN
                    RAISE EXCEPTION 'Hay guías emitidas de verdad: no se puede deshacer';
                END IF;
            END $$;
            DROP TABLE guia_remision;
            DROP FUNCTION guia_emitida_no_cambia();
            ALTER TABLE viaje
                DROP COLUMN remitente, DROP COLUMN remitente_tipo_documento, DROP COLUMN remitente_numero_documento, DROP COLUMN remitente_nombre,
                DROP COLUMN destinatario, DROP COLUMN destinatario_tipo_documento, DROP COLUMN destinatario_numero_documento, DROP COLUMN destinatario_nombre, DROP COLUMN bultos;
        SQL);
    }
};
