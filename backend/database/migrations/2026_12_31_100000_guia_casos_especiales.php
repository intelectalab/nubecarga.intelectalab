<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Lo que sustenta la carga, las guías por evento y las bajas. Eventos y bajas se hacen en SUNAT con Clave SOL (R.S. 123-2022, arts. 7 y 8): aquí se anotan.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE viaje
                ADD COLUMN documentos_relacionados jsonb NOT NULL DEFAULT '[]' CHECK (jsonb_typeof(documentos_relacionados) = 'array'), -- [{tipo, numero}]; al emitir se copian en la guía
                ADD COLUMN remitente_sin_guia boolean NOT NULL DEFAULT false; -- quien envía no está obligado a emitir la suya
            ALTER TABLE datos_documento ADD COLUMN registro_mtc varchar(20);
            ALTER TABLE guia_remision
                ADD COLUMN evento varchar(16) CHECK (evento IN ('CAMBIO_CONDUCTOR', 'CAMBIO_UNIDAD', 'CAMBIO_LLEGADA')),
                ADD COLUMN causa_anulacion varchar(20) CHECK (causa_anulacion IN ('ANTES_DE_SALIR', 'CAMBIO_DESTINATARIO')),
                ADD COLUMN baja_en timestamptz, -- cuándo se dio de baja en SUNAT; anulada_en es cuándo se anotó
                ADD CONSTRAINT guia_evento_con_tipo CHECK ((tipo = 'POR_EVENTO') = (evento IS NOT NULL)),
                ADD CONSTRAINT guia_borrador_de_evento CHECK (estado <> 'BORRADOR' OR tipo = 'POR_EVENTO');
            CREATE INDEX guia_evento_pendiente ON guia_remision (tenant_id, viaje_id) WHERE estado = 'BORRADOR';
        SQL);
        DB::unprepared($this->funcion(<<<'SQL'
                    -- La por evento se prepara aquí y se emite en SUNAT: después solo se anota, o se corrige, su número.
                    IF OLD.tipo = 'POR_EVENTO' AND OLD.estado IN ('BORRADOR', 'ACEPTADA') THEN
                        libres := libres || ARRAY['serie', 'numero', 'fecha_emision', 'emitida_por', 'respondida_en'];
                    END IF;
        SQL, "'causa_anulacion', 'baja_en', "));
    }

    /** Se detiene sin borrar nada si hay guías por evento de verdad. */
    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE guia_remision NO FORCE ROW LEVEL SECURITY;
            DO $$ BEGIN
                IF EXISTS (SELECT 1 FROM guia_remision WHERE tipo = 'POR_EVENTO' AND NOT prueba) THEN
                    RAISE EXCEPTION 'Hay guías por evento emitidas de verdad: no se puede deshacer';
                END IF;
            END $$;
            ALTER TABLE guia_remision FORCE ROW LEVEL SECURITY;
        SQL);
        DB::unprepared($this->funcion('', ''));
        DB::unprepared(<<<'SQL'
            DROP INDEX guia_evento_pendiente;
            ALTER TABLE guia_remision DROP CONSTRAINT guia_borrador_de_evento, DROP COLUMN evento, DROP COLUMN causa_anulacion, DROP COLUMN baja_en;
            ALTER TABLE datos_documento DROP COLUMN registro_mtc;
            ALTER TABLE viaje DROP COLUMN documentos_relacionados, DROP COLUMN remitente_sin_guia;
        SQL);
    }

    private function funcion(string $evento, string $baja): string
    {
        return <<<SQL
            CREATE OR REPLACE FUNCTION guia_emitida_no_cambia() RETURNS trigger
                LANGUAGE plpgsql SET search_path = pg_catalog
                AS \$\$
                DECLARE
                    libres text[] := ARRAY['estado', {$baja}'motivo_anulacion', 'anulada_por', 'anulada_en', 'updated_at'];
                    del_envio text[] := ARRAY['emisor_id', 'serie', 'numero', 'intentos', 'ultimo_intento_en', 'respondida_en', 'codigo_respuesta_sunat', 'mensaje_sunat', 'ruta_xml', 'ruta_cdr'];
                BEGIN
                    IF TG_OP = 'DELETE' THEN
                        RAISE EXCEPTION 'Una guía emitida no se borra' USING ERRCODE = 'check_violation';
                    END IF;
                    IF OLD.estado = 'PENDIENTE_ENVIO' THEN
                        libres := libres || del_envio;
                    END IF;
                    IF OLD.estado = 'ACEPTADA' THEN
                        IF OLD.ruta_xml IS NULL THEN libres := libres || ARRAY['ruta_xml']; END IF;
                        IF OLD.ruta_cdr IS NULL THEN libres := libres || ARRAY['ruta_cdr']; END IF;
                        IF OLD.ruta_pdf IS NULL THEN libres := libres || ARRAY['ruta_pdf']; END IF;
                    END IF;
            {$evento}
                    IF to_jsonb(OLD) - libres <> to_jsonb(NEW) - libres
                        OR (OLD.estado IN ('RECHAZADA', 'ANULADA') AND to_jsonb(OLD) - 'updated_at' <> to_jsonb(NEW) - 'updated_at')
                        OR (OLD.estado = 'ACEPTADA' AND NEW.estado NOT IN ('ACEPTADA', 'ANULADA')) THEN
                        RAISE EXCEPTION 'Una guía emitida no se cambia' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END
                \$\$;
        SQL;
    }
};
