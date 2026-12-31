<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Lo que pasa desde que la unidad sale: pasos, tramos con odómetro, incidencias y anulación (docs 05, 07, 31 y 49).
// Las pólizas y los siniestros del doc 31 se agregan con la pantalla de incidencias.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE viaje
                ADD COLUMN guia_numero varchar(13) CHECK (guia_numero ~ '^[A-Z0-9]{4}-[0-9]{1,8}$'), -- la emitida fuera de NubeCarga
                ADD COLUMN guia_excepcion varchar(300), -- por qué salió sin guía
                ADD COLUMN motivo_anulacion varchar(300),
                ADD COLUMN anulado_por uuid,
                ADD COLUMN anulado_en timestamptz,
                ADD FOREIGN KEY (tenant_id, anulado_por) REFERENCES usuario (tenant_id, id),
                ADD CONSTRAINT viaje_anulado_con_motivo CHECK (num_nonnulls(motivo_anulacion, anulado_por, anulado_en) = CASE WHEN estado = 'ANULADO' THEN 3 ELSE 0 END),
                ADD CONSTRAINT viaje_sale_con_guia CHECK (num_nonnulls(guia_numero, guia_excepcion) = CASE WHEN estado IN ('EN_RUTA', 'INCIDENCIA', 'DESCARGADO', 'CERRADO') THEN 1 ELSE 0 END);

            CREATE TABLE viaje_hito (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                viaje_id uuid NOT NULL,
                tipo varchar(20) NOT NULL CHECK (tipo IN ('SALIDA', 'LLEGADA_CARGA', 'CARGADO', 'LLEGADA_DESCARGA', 'DESCARGADO', 'REGRESO')),
                fecha_hora timestamptz NOT NULL,
                ubicacion varchar(200),
                observacion varchar(300),
                usuario_id uuid NOT NULL, -- quien lo registró o lo corrigió por última vez
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                UNIQUE (tenant_id, viaje_id, tipo),
                FOREIGN KEY (tenant_id, viaje_id) REFERENCES viaje (tenant_id, id),
                FOREIGN KEY (tenant_id, usuario_id) REFERENCES usuario (tenant_id, id)
            );
            SELECT aislar_por_tenant('viaje_hito');

            -- El regreso vacío es un tramo propio: sin él no se sabe cuántos kilómetros se hacen sin carga.
            CREATE TABLE viaje_tramo (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                viaje_id uuid NOT NULL,
                orden smallint NOT NULL CHECK (orden IN (1, 2)),
                origen_ubigeo char(6) NOT NULL REFERENCES ubigeo (codigo),
                destino_ubigeo char(6) NOT NULL REFERENCES ubigeo (codigo),
                estado_carga varchar(16) NOT NULL CHECK (estado_carga IN ('CARGADO', 'VACIO', 'RETORNO_CARGADO')),
                odometro_inicial integer CHECK (odometro_inicial BETWEEN 0 AND 9999999),
                odometro_final integer CHECK (odometro_final BETWEEN 0 AND 9999999),
                -- Derivados: los calcula el servidor y se pueden recalcular.
                nivel_confianza varchar(20) NOT NULL DEFAULT 'DECLARADO' CHECK (nivel_confianza IN ('VALIDADO_GPS', 'VALIDADO_ODOMETRO', 'DECLARADO', 'SOSPECHOSO')),
                incluir_en_indicadores boolean NOT NULL DEFAULT false,
                motivo_exclusion varchar(40),
                fecha_evaluacion timestamptz,
                version_reglas smallint,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                UNIQUE (tenant_id, viaje_id, orden),
                FOREIGN KEY (tenant_id, viaje_id) REFERENCES viaje (tenant_id, id),
                CHECK (odometro_final > odometro_inicial)
            );
            SELECT aislar_por_tenant('viaje_tramo');

            CREATE TABLE incidencia (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                numero integer NOT NULL CHECK (numero > 0), -- correlativo de la empresa
                viaje_id uuid NOT NULL,
                -- Los que iban en ese momento.
                vehiculo_id uuid NOT NULL,
                conductor_id uuid NOT NULL,
                tipo varchar(20) NOT NULL CHECK (tipo IN ('DEMORA', 'AVERIA', 'ACCIDENTE', 'RECHAZO_CARGA', 'ROBO', 'BLOQUEO_VIA', 'CAMBIO_CONDUCTOR')),
                estado varchar(16) NOT NULL DEFAULT 'ABIERTA' CHECK (estado IN ('ABIERTA', 'EN_GESTION', 'CON_ASEGURADORA', 'CERRADA', 'ANULADA')),
                fecha_hora timestamptz NOT NULL,
                ubicacion varchar(200),
                descripcion varchar(1000) NOT NULL,
                detuvo_el_viaje boolean NOT NULL,
                retomo_en timestamptz, -- vacía mientras la unidad sigue detenida
                costo_centimos bigint CHECK (costo_centimos >= 0),
                moneda char(3) NOT NULL DEFAULT 'PEN' CHECK (moneda = 'PEN'),
                responsable varchar(16) CHECK (responsable IN ('CLIENTE', 'EMPRESA', 'CONDUCTOR', 'TERCERO', 'FUERZA_MAYOR')),
                origen varchar(16) NOT NULL DEFAULT 'OFICINA' CHECK (origen IN ('OFICINA', 'APP_CONDUCTOR')),
                motivo_anulacion varchar(300),
                registrada_por uuid NOT NULL,
                cerrada_por uuid,
                cerrada_en timestamptz,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                UNIQUE (tenant_id, numero),
                FOREIGN KEY (tenant_id, viaje_id) REFERENCES viaje (tenant_id, id),
                FOREIGN KEY (tenant_id, vehiculo_id) REFERENCES vehiculo (tenant_id, id),
                FOREIGN KEY (tenant_id, conductor_id) REFERENCES conductor (tenant_id, id),
                FOREIGN KEY (tenant_id, registrada_por) REFERENCES usuario (tenant_id, id),
                FOREIGN KEY (tenant_id, cerrada_por) REFERENCES usuario (tenant_id, id),
                CHECK (retomo_en IS NULL OR (detuvo_el_viaje AND retomo_en > fecha_hora)),
                CHECK (num_nonnulls(responsable, costo_centimos, cerrada_por, cerrada_en) = CASE WHEN estado = 'CERRADA' THEN 4 ELSE 0 END),
                CHECK (estado <> 'CERRADA' OR NOT detuvo_el_viaje OR retomo_en IS NOT NULL),
                CHECK ((estado = 'ANULADA') = (motivo_anulacion IS NOT NULL))
            );
            CREATE INDEX incidencia_por_viaje ON incidencia (tenant_id, viaje_id, fecha_hora);
            SELECT aislar_por_tenant('incidencia');

            CREATE TABLE incidencia_evidencia (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                incidencia_id uuid NOT NULL,
                tipo varchar(12) NOT NULL CHECK (tipo IN ('FOTO', 'ACTA', 'DENUNCIA', 'PARTE')),
                nombre_archivo varchar(150) NOT NULL,
                ruta_s3 varchar(200) NOT NULL UNIQUE,
                tipo_mime varchar(40) NOT NULL CHECK (tipo_mime IN ('application/pdf', 'image/jpeg', 'image/png')),
                tamano_bytes integer NOT NULL CHECK (tamano_bytes > 0),
                huella_sha256 char(64) NOT NULL,
                subida_por uuid NOT NULL,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                FOREIGN KEY (tenant_id, incidencia_id) REFERENCES incidencia (tenant_id, id),
                FOREIGN KEY (tenant_id, subida_por) REFERENCES usuario (tenant_id, id),
                CHECK (tipo <> 'FOTO' OR tipo_mime <> 'application/pdf')
            );
            CREATE INDEX evidencia_por_incidencia ON incidencia_evidencia (tenant_id, incidencia_id);
            SELECT aislar_por_tenant('incidencia_evidencia');
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE incidencia_evidencia, incidencia, viaje_tramo, viaje_hito;
            ALTER TABLE viaje DROP COLUMN guia_numero, DROP COLUMN guia_excepcion, DROP COLUMN motivo_anulacion, DROP COLUMN anulado_por, DROP COLUMN anulado_en;
        SQL);
    }
};
