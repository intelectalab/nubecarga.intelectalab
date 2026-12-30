<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Lo que NubeCarga publica en su página: planes, documentos legales y datos del negocio. No es de una empresa cliente: no lleva tenant_id.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            -- Cada cambio es una versión nueva. La vigente es la última; las anteriores dicen qué se ofrecía y a qué precio.
            CREATE TABLE plan_version (
                id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                codigo varchar(20) NOT NULL CHECK (codigo IN ('CUMPLIMIENTO', 'OPERACION', 'GESTION')),
                version integer NOT NULL CHECK (version > 0),
                nombre varchar(40) NOT NULL,
                para varchar(200) NOT NULL,
                nota varchar(120),
                incluye jsonb NOT NULL CHECK (jsonb_typeof(incluye) = 'array'),
                no_incluye varchar(120),
                etiqueta varchar(40), -- lo destaca en la página
                precio_centimos integer CHECK (precio_centimos > 0),
                moneda char(3) NOT NULL DEFAULT 'PEN' CHECK (moneda = 'PEN'),
                modalidad varchar(20) NOT NULL CHECK (modalidad IN ('MES', 'VEHICULO_MES')),
                precio_visible boolean NOT NULL DEFAULT false,
                usuario_id uuid REFERENCES superadmin_usuario (id),
                created_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (codigo, version),
                CHECK (NOT precio_visible OR precio_centimos IS NOT NULL)
            );

            CREATE TABLE documento_legal (
                id uuid PRIMARY KEY,
                tipo varchar(20) NOT NULL CHECK (tipo IN ('TERMINOS', 'PRIVACIDAD')),
                estado varchar(20) NOT NULL DEFAULT 'BORRADOR' CHECK (estado IN ('BORRADOR', 'PUBLICADO', 'REEMPLAZADO', 'DESCARTADO')),
                version integer, -- se asigna al publicar
                titulo varchar(120) NOT NULL,
                cuerpo text NOT NULL CHECK (length(cuerpo) <= 60000),
                cambio varchar(300),
                revisado boolean NOT NULL DEFAULT false, -- por un abogado
                usuario_id uuid NOT NULL REFERENCES superadmin_usuario (id),
                publicado_por uuid REFERENCES superadmin_usuario (id),
                publicado_at timestamptz,
                created_at timestamptz NOT NULL, updated_at timestamptz NOT NULL,
                UNIQUE (tipo, version),
                CHECK ((estado IN ('PUBLICADO', 'REEMPLAZADO')) = (version IS NOT NULL AND publicado_at IS NOT NULL AND publicado_por IS NOT NULL))
            );
            CREATE UNIQUE INDEX documento_legal_un_borrador ON documento_legal (tipo) WHERE estado = 'BORRADOR';
            CREATE UNIQUE INDEX documento_legal_un_publicado ON documento_legal (tipo) WHERE estado = 'PUBLICADO';

            -- Lo publicado no se corrige: solo puede pasar a reemplazado.
            CREATE OR REPLACE FUNCTION documento_legal_no_se_corrige() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.estado = 'BORRADOR' THEN RETURN NEW; END IF;
                IF OLD.estado = 'PUBLICADO' AND NEW.estado = 'REEMPLAZADO'
                    AND (to_jsonb(NEW) - 'estado' - 'updated_at') = (to_jsonb(OLD) - 'estado' - 'updated_at') THEN RETURN NEW; END IF;
                RAISE EXCEPTION 'Un documento legal publicado no se modifica' USING ERRCODE = 'integrity_constraint_violation';
            END $$;
            CREATE TRIGGER documento_legal_inmutable BEFORE UPDATE ON documento_legal FOR EACH ROW EXECUTE FUNCTION documento_legal_no_se_corrige();

            CREATE TABLE dato_negocio (
                id smallint PRIMARY KEY DEFAULT 1 CHECK (id = 1), -- una sola fila
                razon_social varchar(200) NOT NULL,
                ruc char(11) NOT NULL CHECK (ruc ~ '^\d{11}$'),
                direccion varchar(250),
                correo varchar(254), -- el que se publica
                whatsapp varchar(15) CHECK (whatsapp ~ '^\d{9,15}$'), -- con código de país
                correo_avisos varchar(254), -- a donde llegan las solicitudes; no se publica
                updated_at timestamptz NOT NULL DEFAULT now()
            );

            INSERT INTO dato_negocio (razon_social, ruc) VALUES ('GRUPO DE SOLUCIONES CREATIVAS', '20607431117');
            -- Textos y montos del prototipo. Los montos entran ocultos: el doc 25 pide no publicar todavía una lista de precios.
            INSERT INTO plan_version (codigo, version, nombre, para, nota, incluye, no_incluye, etiqueta, precio_centimos, modalidad) VALUES
                ('CUMPLIMIENTO', 1, 'Cumplimiento', 'Para el que necesita resolver la GRE antes del plazo y nada más.', 'Hasta 5 unidades',
                    '["GRE Remitente y Transportista", "Calculadora de detracción", "Control de vencimientos MTC y Sutran", "Facturación del flete"]', 'Sin costeo ni liquidación', NULL, 22000, 'MES'),
                ('OPERACION', 1, 'Operación', 'Para la empresa con flota y despacho diario.', 'Desde 8 unidades, por vehículo activo',
                    '["Todo lo del plan Cumplimiento", "Programación del día y viajes", "Tarifario, convenios y cotizador", "Portal del cliente", "Subcontratación de terceros"]', NULL, 'Para flota con despacho', 4200, 'VEHICULO_MES'),
                ('GESTION', 1, 'Gestión', 'Para el que quiere saber cuánto gana en cada viaje.', 'Desde 8 unidades, por vehículo activo',
                    '["Todo lo del plan Operación", "Costeo y liquidación de viaje", "Combustible, rendimiento y mantenimiento", "App del conductor con operación sin señal", "Reportes de rentabilidad"]', NULL, NULL, 6200, 'VEHICULO_MES');

            -- La página solo lee, y de los legales solo ve lo publicado.
            REVOKE ALL ON plan_version, documento_legal, dato_negocio FROM nubecarga_app;
            GRANT SELECT ON plan_version, documento_legal, dato_negocio TO nubecarga_app;
            GRANT SELECT, INSERT ON plan_version TO nubecarga_plataforma;
            GRANT SELECT, INSERT, UPDATE ON documento_legal TO nubecarga_plataforma;
            GRANT SELECT, UPDATE ON dato_negocio TO nubecarga_plataforma;
            ALTER TABLE documento_legal ENABLE ROW LEVEL SECURITY;
            CREATE POLICY pagina_lee_lo_publicado ON documento_legal FOR SELECT TO nubecarga_app USING (estado = 'PUBLICADO');
            CREATE POLICY superadmin_gestiona ON documento_legal TO nubecarga_plataforma USING (true) WITH CHECK (true);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE dato_negocio, documento_legal, plan_version; DROP FUNCTION documento_legal_no_se_corrige();');
    }
};
