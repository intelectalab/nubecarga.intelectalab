<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Segundo factor opcional por aplicación autenticadora (doc 04) y datos para consultar la auditoría.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE segundo_factor (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL,
                usuario_id uuid NOT NULL,
                secreto text NOT NULL, -- cifrado con la llave de la aplicación
                confirmado_en timestamptz,
                ultimo_paso bigint NOT NULL DEFAULT 0, -- último código aceptado: no se puede repetir
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                FOREIGN KEY (tenant_id, usuario_id) REFERENCES usuario (tenant_id, id)
            );
            CREATE UNIQUE INDEX segundo_factor_unico ON segundo_factor (tenant_id, usuario_id) WHERE deleted_at IS NULL;
            SELECT aislar_por_tenant('segundo_factor');

            CREATE TABLE codigo_respaldo (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL,
                segundo_factor_id uuid NOT NULL,
                codigo_hash char(64) NOT NULL,
                usado_en timestamptz,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                FOREIGN KEY (tenant_id, segundo_factor_id) REFERENCES segundo_factor (tenant_id, id)
            );
            CREATE INDEX codigo_respaldo_disponibles ON codigo_respaldo (tenant_id, segundo_factor_id) WHERE usado_en IS NULL;
            SELECT aislar_por_tenant('codigo_respaldo');

            -- El rol que tenía la persona en ese momento: puede cambiar después.
            ALTER TABLE log_auditoria ADD COLUMN rol_codigo varchar(20) REFERENCES rol (codigo);
            CREATE INDEX log_auditoria_usuario ON log_auditoria (tenant_id, usuario_id, fecha_hora DESC);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE log_auditoria DROP COLUMN rol_codigo; DROP INDEX log_auditoria_usuario; DROP TABLE codigo_respaldo, segundo_factor;');
    }
};
