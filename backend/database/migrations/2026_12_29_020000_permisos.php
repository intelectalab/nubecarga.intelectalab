<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Lo que cada empresa cambia sobre la matriz base de permisos (doc 17). La matriz vive en el dominio.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE permiso_empresa (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                rol_codigo varchar(20) NOT NULL REFERENCES rol (codigo),
                permiso varchar(40) NOT NULL,
                permitido boolean NOT NULL,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, rol_codigo, permiso)
            );
            SELECT aislar_por_tenant('permiso_empresa');

            CREATE TABLE usuario_permiso (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL,
                usuario_id uuid NOT NULL,
                permiso varchar(40) NOT NULL,
                permitido boolean NOT NULL,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                FOREIGN KEY (tenant_id, usuario_id) REFERENCES usuario (tenant_id, id)
            );
            CREATE UNIQUE INDEX usuario_permiso_unico ON usuario_permiso (tenant_id, usuario_id, permiso) WHERE deleted_at IS NULL;
            SELECT aislar_por_tenant('usuario_permiso');

            CREATE INDEX usuario_por_nombre ON usuario (tenant_id, nombre) WHERE deleted_at IS NULL;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP INDEX usuario_por_nombre; DROP TABLE usuario_permiso, permiso_empresa;');
    }
};
