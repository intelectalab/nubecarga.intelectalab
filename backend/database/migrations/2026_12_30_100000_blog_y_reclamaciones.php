<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Blog y libro de reclamaciones virtual de la página. Son de NubeCarga y no de una empresa cliente: no llevan tenant_id.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE blog_articulo (
                id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                slug varchar(160) NOT NULL UNIQUE CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$'), -- su dirección; no cambia después de publicar
                titulo varchar(140) NOT NULL,
                resumen varchar(300),
                categoria varchar(20) NOT NULL CHECK (categoria IN ('NORMATIVA', 'TRIBUTARIO', 'OPERACION', 'COSTOS')),
                cuerpo text NOT NULL DEFAULT '' CHECK (length(cuerpo) <= 60000),
                imagen varchar(40) CHECK (imagen ~ '^[0-9a-z]{26}\.jpg$'),
                imagen_texto varchar(200), -- qué muestra, para quien no puede verla
                estado varchar(20) NOT NULL DEFAULT 'BORRADOR' CHECK (estado IN ('BORRADOR', 'PUBLICADO')),
                publicado_at timestamptz, -- con fecha futura queda programado
                usuario_id uuid REFERENCES superadmin_usuario (id),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(), deleted_at timestamptz,
                CHECK (estado <> 'PUBLICADO' OR (publicado_at IS NOT NULL AND resumen IS NOT NULL AND cuerpo <> ''))
            );
            CREATE INDEX blog_articulo_publicados ON blog_articulo (publicado_at DESC) WHERE estado = 'PUBLICADO' AND deleted_at IS NULL;

            -- La norma pide numeración correlativa: el número sale de aquí, en la misma operación que guarda la hoja, y no deja saltos.
            CREATE TABLE reclamacion_contador (id smallint PRIMARY KEY DEFAULT 1 CHECK (id = 1), ultimo integer NOT NULL DEFAULT 0);
            INSERT INTO reclamacion_contador DEFAULT VALUES;

            CREATE TABLE reclamacion (
                id uuid PRIMARY KEY,
                correlativo integer NOT NULL UNIQUE CHECK (correlativo > 0),
                codigo_libro varchar(20) NOT NULL, -- código de identificación del libro
                tipo varchar(10) NOT NULL CHECK (tipo IN ('RECLAMO', 'QUEJA')),
                nombre varchar(120) NOT NULL,
                documento_tipo varchar(10) NOT NULL CHECK (documento_tipo IN ('DNI', 'CE', 'PASAPORTE', 'RUC')),
                documento_numero varchar(15) NOT NULL,
                domicilio varchar(250) NOT NULL,
                telefono varchar(20),
                email varchar(254) NOT NULL,
                menor boolean NOT NULL DEFAULT false,
                apoderado_nombre varchar(120), apoderado_domicilio varchar(250), apoderado_telefono varchar(20), apoderado_email varchar(254),
                bien varchar(10) NOT NULL CHECK (bien IN ('SERVICIO', 'PRODUCTO')),
                descripcion varchar(500) NOT NULL,
                monto_centimos integer CHECK (monto_centimos > 0),
                moneda char(3) NOT NULL DEFAULT 'PEN' CHECK (moneda = 'PEN'),
                detalle varchar(3000) NOT NULL,
                pedido varchar(1500) NOT NULL,
                conformidad_texto text NOT NULL, -- reemplaza a la firma
                ip inet,
                vence date NOT NULL,
                respuesta varchar(5000), respondida_at timestamptz, respondida_por uuid REFERENCES superadmin_usuario (id),
                respuesta_enviada_at timestamptz,
                created_at timestamptz NOT NULL,
                CHECK (NOT menor OR apoderado_nombre IS NOT NULL),
                CHECK ((respuesta IS NULL) = (respondida_at IS NULL) AND (respuesta IS NULL) = (respondida_por IS NULL)),
                CHECK (respuesta_enviada_at IS NULL OR respuesta IS NOT NULL)
            );
            CREATE INDEX reclamacion_por_responder ON reclamacion (vence) WHERE respuesta IS NULL;

            -- Una respuesta dada no se cambia. La hoja tampoco: nadie tiene permiso para modificar sus datos.
            CREATE OR REPLACE FUNCTION reclamacion_respuesta_unica() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.respuesta IS NOT NULL AND (NEW.respuesta, NEW.respondida_at, NEW.respondida_por) IS DISTINCT FROM (OLD.respuesta, OLD.respondida_at, OLD.respondida_por) THEN
                    RAISE EXCEPTION 'La respuesta de una hoja de reclamación no se cambia' USING ERRCODE = 'integrity_constraint_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER reclamacion_inmutable BEFORE UPDATE ON reclamacion FOR EACH ROW EXECUTE FUNCTION reclamacion_respuesta_unica();

            REVOKE ALL ON blog_articulo, reclamacion, reclamacion_contador FROM nubecarga_app;
            -- La página lee solo lo publicado, y del libro solo puede agregar hojas: no puede leerlas.
            GRANT SELECT ON blog_articulo TO nubecarga_app;
            GRANT INSERT ON reclamacion TO nubecarga_app;
            GRANT SELECT, UPDATE (ultimo) ON reclamacion_contador TO nubecarga_app;
            GRANT SELECT, INSERT, UPDATE ON blog_articulo TO nubecarga_plataforma;
            GRANT SELECT, UPDATE (respuesta, respondida_at, respondida_por, respuesta_enviada_at) ON reclamacion TO nubecarga_plataforma;
            ALTER TABLE blog_articulo ENABLE ROW LEVEL SECURITY;
            CREATE POLICY pagina_lee_lo_publicado ON blog_articulo FOR SELECT TO nubecarga_app USING (estado = 'PUBLICADO' AND publicado_at <= now() AND deleted_at IS NULL);
            CREATE POLICY superadmin_gestiona ON blog_articulo TO nubecarga_plataforma USING (true) WITH CHECK (true);

            -- La dueña decidió el 30/12/2026 mostrar los precios en la página.
            INSERT INTO plan_version (codigo, version, nombre, para, nota, incluye, no_incluye, etiqueta, precio_centimos, moneda, modalidad, precio_visible)
            SELECT codigo, version + 1, nombre, para, nota, incluye, no_incluye, etiqueta, precio_centimos, moneda, modalidad, true
            FROM (SELECT DISTINCT ON (codigo) * FROM plan_version ORDER BY codigo, version DESC) p WHERE NOT precio_visible AND precio_centimos IS NOT NULL;
        SQL);

        // Los tres artículos escritos en el prototipo entran como borrador: hay que revisarlos antes de publicar.
        foreach ([
            ['gre-transportista-que-cambia-el-1-de-marzo-de-2027', 'GRE Transportista: qué cambia el 1 de marzo de 2027', 'La última tolerancia de no sanción vence el 28 de febrero. Qué tiene que estar listo antes.', 'NORMATIVA'],
            ['por-que-su-detraccion-de-transporte-casi-siempre-sale-mal', 'Por qué su detracción de transporte casi siempre sale mal', 'El piso del 70 % y el factor 1.4 son los dos puntos donde se equivoca casi todo el mundo.', 'TRIBUTARIO'],
            ['el-retorno-vacio-se-come-el-margen-que-usted-cree-tener', 'El retorno vacío se come el margen que usted cree tener', 'Cómo medir qué porcentaje de sus kilómetros va sin carga y qué rutas lo subsidian.', 'OPERACION'],
        ] as [$slug, $titulo, $resumen, $categoria]) {
            DB::table('blog_articulo')->insert(compact('slug', 'titulo', 'resumen', 'categoria')
                + ['cuerpo' => trim(str_replace("\r", '', file_get_contents(app_path("Modulos/Superadmin/Infraestructura/Textos/blog/{$slug}.txt"))))]);
        }
    }

    public function down(): void
    {
        // Las versiones de los planes se quedan: son historia de lo que se publicó.
        DB::unprepared('DROP TABLE reclamacion, reclamacion_contador, blog_articulo; DROP FUNCTION reclamacion_respuesta_unica();');
    }
};
