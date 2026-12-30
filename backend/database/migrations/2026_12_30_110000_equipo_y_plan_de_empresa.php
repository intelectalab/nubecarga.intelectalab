<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Roles del equipo de NubeCarga y plan contratado por cada empresa. Son datos de NubeCarga, no de la empresa: no llevan tenant_id
// y el sistema de las empresas no puede leerlos.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            -- Las cuentas que ya existen se crearon desde el servidor: administran el equipo. Las nuevas nacen sin ese permiso.
            ALTER TABLE superadmin_usuario ADD COLUMN rol varchar(20) NOT NULL DEFAULT 'ADMINISTRADOR' CHECK (rol IN ('ADMINISTRADOR', 'COLABORADOR'));
            ALTER TABLE superadmin_usuario ALTER COLUMN rol SET DEFAULT 'COLABORADOR';
            ALTER TABLE superadmin_usuario DROP CONSTRAINT superadmin_usuario_estado_check;
            ALTER TABLE superadmin_usuario ADD CONSTRAINT superadmin_usuario_estado_check CHECK (estado IN ('INVITADO', 'ACTIVO', 'RETIRADO'));
            -- A quien se retira no le queda con qué entrar.
            ALTER TABLE superadmin_usuario ADD CONSTRAINT superadmin_usuario_retirado_check
                CHECK (estado <> 'RETIRADO' OR (password_hash IS NULL AND secreto IS NULL AND activacion_hash IS NULL));

            -- Cada fila rige desde su fecha hasta que empieza la siguiente. No se corrige: se anula y se agrega otra.
            CREATE TABLE empresa_plan (
                id uuid PRIMARY KEY,
                empresa_id uuid NOT NULL REFERENCES tenant (id),
                plan_version_id uuid NOT NULL REFERENCES plan_version (id), -- lo que se ofrecía al contratar
                precio_centimos integer NOT NULL CHECK (precio_centimos >= 0), -- el acordado
                moneda char(3) NOT NULL DEFAULT 'PEN' CHECK (moneda = 'PEN'),
                modalidad varchar(20) NOT NULL CHECK (modalidad IN ('MES', 'VEHICULO_MES')),
                desde date NOT NULL,
                nota varchar(300),
                usuario_id uuid NOT NULL REFERENCES superadmin_usuario (id),
                created_at timestamptz NOT NULL,
                anulado_at timestamptz,
                anulado_por uuid REFERENCES superadmin_usuario (id),
                CHECK ((anulado_at IS NULL) = (anulado_por IS NULL))
            );
            CREATE UNIQUE INDEX empresa_plan_uno_por_fecha ON empresa_plan (empresa_id, desde) WHERE anulado_at IS NULL;

            REVOKE ALL ON empresa_plan FROM nubecarga_app;
            GRANT SELECT, INSERT, UPDATE (anulado_at, anulado_por) ON empresa_plan TO nubecarga_plataforma;
            -- Para contar solo los vehículos activos. Las placas y los demás datos siguen fuera de su alcance.
            GRANT SELECT (estado) ON vehiculo TO nubecarga_plataforma;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            REVOKE SELECT (estado) ON vehiculo FROM nubecarga_plataforma;
            DROP TABLE empresa_plan;
            ALTER TABLE superadmin_usuario DROP CONSTRAINT superadmin_usuario_retirado_check;
            -- Sin el estado «retirado», la cuenta vuelve a invitada: tampoco puede entrar.
            UPDATE superadmin_usuario SET estado = 'INVITADO' WHERE estado = 'RETIRADO';
            ALTER TABLE superadmin_usuario DROP CONSTRAINT superadmin_usuario_estado_check;
            ALTER TABLE superadmin_usuario ADD CONSTRAINT superadmin_usuario_estado_check CHECK (estado IN ('INVITADO', 'ACTIVO'));
            ALTER TABLE superadmin_usuario DROP COLUMN rol;
        SQL);
    }
};
