<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Empresas, usuarios, sesiones, enlaces de un solo uso y auditoría (docs 04, 05 y 17).
return new class extends Migration
{
    private const ROLES = [
        'ADMINISTRADOR' => 'Administrador',
        'OPERACIONES' => 'Operaciones',
        'CONTABILIDAD' => 'Contabilidad',
        'TALLER' => 'Taller',
        'CONDUCTOR' => 'Conductor',
        'CLIENTE' => 'Cliente',
    ];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE tenant (
                id uuid PRIMARY KEY,
                ruc char(11) NOT NULL UNIQUE CHECK (ruc ~ '^[0-9]{11}$'),
                razon_social varchar(200) NOT NULL,
                nombre_comercial varchar(200),
                estado varchar(20) NOT NULL DEFAULT 'ACTIVO' CHECK (estado IN ('ACTIVO', 'SUSPENDIDO')),
                fecha_alta timestamptz NOT NULL,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz
            );
            -- La empresa no tiene tenant_id: ella misma es la empresa. Su regla compara el id.
            ALTER TABLE tenant ENABLE ROW LEVEL SECURITY;
            ALTER TABLE tenant FORCE ROW LEVEL SECURITY;
            CREATE POLICY solo_la_propia ON tenant USING (id = tenant_actual()) WITH CHECK (id = tenant_actual());
            REVOKE UPDATE ON tenant FROM nubecarga_app;

            CREATE TABLE sucursal (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                nombre varchar(120) NOT NULL,
                direccion varchar(250),
                ubigeo char(6) CHECK (ubigeo ~ '^[0-9]{6}$'),
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id)
            );
            CREATE UNIQUE INDEX sucursal_nombre_unico ON sucursal (tenant_id, lower(nombre)) WHERE deleted_at IS NULL;
            SELECT aislar_por_tenant('sucursal');

            -- Los seis perfiles base son iguales para todas las empresas: la app solo los lee.
            CREATE TABLE rol (
                id uuid PRIMARY KEY,
                codigo varchar(20) NOT NULL UNIQUE,
                nombre varchar(60) NOT NULL
            );
            REVOKE INSERT, UPDATE ON rol FROM nubecarga_app;

            CREATE TABLE usuario (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                nombre varchar(120) NOT NULL,
                email varchar(254) NOT NULL CHECK (email = lower(email)),
                password_hash varchar(255),
                rol_id uuid NOT NULL REFERENCES rol (id),
                estado varchar(20) NOT NULL DEFAULT 'INVITADO' CHECK (estado IN ('INVITADO', 'ACTIVO', 'SUSPENDIDO')),
                todas_las_sucursales boolean NOT NULL DEFAULT false,
                ultimo_acceso timestamptz,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                CHECK (estado <> 'ACTIVO' OR password_hash IS NOT NULL)
            );
            -- Un correo pertenece a una sola empresa (decidido el 29/12/2026).
            CREATE UNIQUE INDEX usuario_email_unico ON usuario (email) WHERE deleted_at IS NULL;
            SELECT aislar_por_tenant('usuario');

            CREATE TABLE usuario_sucursal (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL,
                usuario_id uuid NOT NULL,
                sucursal_id uuid NOT NULL,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                FOREIGN KEY (tenant_id, usuario_id) REFERENCES usuario (tenant_id, id),
                FOREIGN KEY (tenant_id, sucursal_id) REFERENCES sucursal (tenant_id, id)
            );
            CREATE UNIQUE INDEX usuario_sucursal_unica ON usuario_sucursal (tenant_id, usuario_id, sucursal_id) WHERE deleted_at IS NULL;
            SELECT aislar_por_tenant('usuario_sucursal');

            -- De los códigos solo se guarda su huella: quien lea la base no puede usarlos.
            CREATE TABLE sesion (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL,
                usuario_id uuid NOT NULL,
                acceso_hash char(64) NOT NULL UNIQUE,
                acceso_vence timestamptz NOT NULL,
                refresco_hash char(64) NOT NULL UNIQUE,
                refresco_anterior_hash char(64) UNIQUE,
                renovada_en timestamptz,
                vence timestamptz NOT NULL,
                vence_maximo timestamptz NOT NULL,
                revocada_en timestamptz,
                ip inet,
                agente varchar(300),
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                FOREIGN KEY (tenant_id, usuario_id) REFERENCES usuario (tenant_id, id)
            );
            CREATE INDEX sesion_abiertas ON sesion (tenant_id, usuario_id) WHERE revocada_en IS NULL;
            SELECT aislar_por_tenant('sesion');

            CREATE TABLE enlace_acceso (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL,
                usuario_id uuid NOT NULL,
                tipo varchar(20) NOT NULL CHECK (tipo IN ('INVITACION', 'RECUPERACION')),
                codigo_hash char(64) NOT NULL UNIQUE,
                vence timestamptz NOT NULL,
                usado_en timestamptz,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                FOREIGN KEY (tenant_id, usuario_id) REFERENCES usuario (tenant_id, id)
            );
            CREATE INDEX enlace_acceso_pendientes ON enlace_acceso (tenant_id, usuario_id) WHERE usado_en IS NULL;
            SELECT aislar_por_tenant('enlace_acceso');

            -- Libro: la app agrega y lee, nunca corrige.
            CREATE TABLE log_auditoria (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                usuario_id uuid,
                fecha_hora timestamptz NOT NULL,
                entidad varchar(60) NOT NULL,
                entidad_id uuid,
                accion varchar(60) NOT NULL,
                valores_antes jsonb,
                valores_despues jsonb,
                ip inet,
                agente varchar(300),
                FOREIGN KEY (tenant_id, usuario_id) REFERENCES usuario (tenant_id, id)
            );
            CREATE INDEX log_auditoria_fecha ON log_auditoria (tenant_id, fecha_hora DESC);
            CREATE INDEX log_auditoria_entidad ON log_auditoria (tenant_id, entidad, entidad_id);
            SELECT aislar_por_tenant('log_auditoria');
            REVOKE UPDATE ON log_auditoria FROM nubecarga_app;

            -- Al ingresar todavía no se sabe la empresa. Estas reglas dejan leer, y solo leer, la única fila
            -- cuyo correo o código se conoce completo. Nunca permiten listar.
            CREATE OR REPLACE FUNCTION busqueda_actual() RETURNS text
                LANGUAGE sql STABLE SET search_path = pg_catalog
                AS $$ SELECT NULLIF(current_setting('app.busqueda', true), '') $$;
            CREATE POLICY busqueda_exacta ON usuario FOR SELECT USING (email = busqueda_actual());
            CREATE POLICY busqueda_exacta ON sesion FOR SELECT
                USING (busqueda_actual() IN (acceso_hash, refresco_hash, refresco_anterior_hash));
            CREATE POLICY busqueda_exacta ON enlace_acceso FOR SELECT USING (codigo_hash = busqueda_actual());
        SQL);

        foreach (self::ROLES as $codigo => $nombre) {
            DB::table('rol')->insert(['id' => Str::ulid()->toRfc4122(), 'codigo' => $codigo, 'nombre' => $nombre]);
        }
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE log_auditoria, enlace_acceso, sesion, usuario_sucursal, usuario, rol, sucursal, tenant;
            DROP FUNCTION busqueda_actual();
        SQL);
    }
};
