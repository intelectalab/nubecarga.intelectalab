<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Administración de NubeCarga: quién entra, qué hace y qué puede ver de las empresas y de las solicitudes de demostración.
// Nada de esto es de una empresa cliente: por eso las tablas no llevan tenant_id.
return new class extends Migration
{
    public function up(): void
    {
        if (DB::selectOne("SELECT 1 FROM pg_roles WHERE rolname = 'nubecarga_plataforma'") === null) {
            throw new RuntimeException('Falta el usuario «nubecarga_plataforma» en PostgreSQL. Créelo como indica el README, en «Superadmin», y vuelva a migrar.');
        }

        DB::unprepared(<<<'SQL'
            GRANT USAGE ON SCHEMA public TO nubecarga_plataforma;

            CREATE TABLE superadmin_usuario (
                id uuid PRIMARY KEY,
                nombre varchar(120) NOT NULL,
                email varchar(254) NOT NULL UNIQUE CHECK (email = lower(email)),
                password_hash varchar(255),
                secreto text, -- del segundo factor, cifrado con la llave de la aplicación
                ultimo_paso bigint NOT NULL DEFAULT 0, -- último código aceptado: no se puede repetir
                estado varchar(20) NOT NULL DEFAULT 'INVITADO' CHECK (estado IN ('INVITADO', 'ACTIVO')),
                activacion_hash char(64) UNIQUE,
                activacion_vence timestamptz,
                ultimo_acceso timestamptz,
                created_at timestamptz, updated_at timestamptz,
                -- El segundo factor es obligatorio: sin él, la cuenta no puede estar activa.
                CHECK (estado <> 'ACTIVO' OR (password_hash IS NOT NULL AND secreto IS NOT NULL))
            );

            CREATE TABLE superadmin_sesion (
                id uuid PRIMARY KEY,
                usuario_id uuid NOT NULL REFERENCES superadmin_usuario (id),
                codigo_hash char(64) NOT NULL UNIQUE,
                ultimo_uso timestamptz NOT NULL,
                vence timestamptz NOT NULL,
                revocada_en timestamptz,
                ip inet,
                agente varchar(300),
                created_at timestamptz, updated_at timestamptz
            );
            CREATE INDEX superadmin_sesion_abiertas ON superadmin_sesion (usuario_id) WHERE revocada_en IS NULL;

            -- Libro: se agrega y se lee, nunca se corrige.
            CREATE TABLE superadmin_auditoria (
                id uuid PRIMARY KEY,
                usuario_id uuid REFERENCES superadmin_usuario (id),
                fecha_hora timestamptz NOT NULL,
                accion varchar(60) NOT NULL,
                entidad varchar(60),
                entidad_id uuid,
                sobre varchar(200),
                detalle varchar(500),
                ip inet,
                agente varchar(300)
            );
            CREATE INDEX superadmin_auditoria_fecha ON superadmin_auditoria (fecha_hora DESC);
            CREATE INDEX superadmin_auditoria_entidad ON superadmin_auditoria (entidad, entidad_id);

            ALTER TABLE solicitud_demo
                ADD COLUMN origen varchar(10) NOT NULL DEFAULT 'WEB' CHECK (origen IN ('WEB', 'MANUAL')),
                ADD COLUMN empresa_id uuid UNIQUE REFERENCES tenant (id); -- la empresa que se creó con ella

            CREATE TABLE solicitud_nota (
                id uuid PRIMARY KEY,
                solicitud_id uuid NOT NULL REFERENCES solicitud_demo (id),
                usuario_id uuid NOT NULL REFERENCES superadmin_usuario (id),
                texto varchar(1000) NOT NULL,
                created_at timestamptz NOT NULL
            );
            CREATE INDEX solicitud_nota_por_solicitud ON solicitud_nota (solicitud_id, created_at DESC);

            -- El sistema de los clientes no puede ver ni tocar nada de esto.
            REVOKE ALL ON superadmin_usuario, superadmin_sesion, superadmin_auditoria, solicitud_nota FROM nubecarga_app;

            -- El superadmin no borra filas de ninguna tabla.
            GRANT SELECT, INSERT, UPDATE ON superadmin_usuario, superadmin_sesion TO nubecarga_plataforma;
            GRANT SELECT, INSERT ON superadmin_auditoria, solicitud_nota TO nubecarga_plataforma;
            GRANT SELECT, INSERT, UPDATE (etapa, empresa_id, updated_at, deleted_at) ON solicitud_demo TO nubecarga_plataforma;

            -- De las empresas: sus datos de alta y su estado. De sus personas, nombre y correo, sin contraseñas.
            -- De sus unidades, solo cuántas son. Viajes, tarifas, clientes, conductores, rutas y documentos quedan fuera.
            GRANT SELECT, UPDATE (estado, updated_at) ON tenant TO nubecarga_plataforma;
            GRANT SELECT (id, tenant_id, nombre, email, rol_id, estado, ultimo_acceso, created_at, deleted_at) ON usuario TO nubecarga_plataforma;
            GRANT SELECT ON rol TO nubecarga_plataforma;
            GRANT SELECT (id, tenant_id, deleted_at) ON vehiculo, remolque TO nubecarga_plataforma;
            CREATE POLICY superadmin_lee ON tenant FOR SELECT TO nubecarga_plataforma USING (true);
            CREATE POLICY superadmin_cambia ON tenant FOR UPDATE TO nubecarga_plataforma USING (true) WITH CHECK (true);
            CREATE POLICY superadmin_lee ON usuario FOR SELECT TO nubecarga_plataforma USING (true);
            CREATE POLICY superadmin_cuenta ON vehiculo FOR SELECT TO nubecarga_plataforma USING (true);
            CREATE POLICY superadmin_cuenta ON remolque FOR SELECT TO nubecarga_plataforma USING (true);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP POLICY superadmin_cuenta ON remolque;
            DROP POLICY superadmin_cuenta ON vehiculo;
            DROP POLICY superadmin_lee ON usuario;
            DROP POLICY superadmin_cambia ON tenant;
            DROP POLICY superadmin_lee ON tenant;
            REVOKE ALL ON tenant, rol, solicitud_demo FROM nubecarga_plataforma;
            REVOKE SELECT (id, tenant_id, nombre, email, rol_id, estado, ultimo_acceso, created_at, deleted_at) ON usuario FROM nubecarga_plataforma;
            REVOKE SELECT (id, tenant_id, deleted_at) ON vehiculo, remolque FROM nubecarga_plataforma;
            DROP TABLE solicitud_nota, superadmin_auditoria, superadmin_sesion, superadmin_usuario;
            ALTER TABLE solicitud_demo DROP COLUMN empresa_id, DROP COLUMN origen;
            REVOKE USAGE ON SCHEMA public FROM nubecarga_plataforma;
        SQL);
    }
};
