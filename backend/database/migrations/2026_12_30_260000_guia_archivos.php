<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Los archivos de una guía llegan después de aceptada: cada uno se anota una sola vez y ya no cambia.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared('ALTER TABLE guia_remision ADD COLUMN ruta_pdf varchar(200);');
        DB::unprepared($this->funcion(<<<'SQL'
                    IF OLD.estado = 'ACEPTADA' THEN
                        IF OLD.ruta_xml IS NULL THEN libres := libres || ARRAY['ruta_xml']; END IF;
                        IF OLD.ruta_cdr IS NULL THEN libres := libres || ARRAY['ruta_cdr']; END IF;
                        IF OLD.ruta_pdf IS NULL THEN libres := libres || ARRAY['ruta_pdf']; END IF;
                    END IF;
        SQL));
    }

    /** Los archivos guardados no se borran: solo se olvida dónde está el PDF. */
    public function down(): void
    {
        DB::unprepared($this->funcion(''));
        DB::unprepared('ALTER TABLE guia_remision DROP COLUMN ruta_pdf;');
    }

    private function funcion(string $archivos): string
    {
        return <<<SQL
            CREATE OR REPLACE FUNCTION guia_emitida_no_cambia() RETURNS trigger
                LANGUAGE plpgsql SET search_path = pg_catalog
                AS \$\$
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
            {$archivos}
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
