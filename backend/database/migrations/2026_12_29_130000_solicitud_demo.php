<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Pedidos de demostración que llegan de la página pública (doc 25). Son de NubeCarga y no de una empresa cliente: por eso no llevan tenant_id.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE solicitud_demo (
                id uuid PRIMARY KEY,
                nombre varchar(120) NOT NULL,
                empresa varchar(200) NOT NULL,
                ruc char(11) CHECK (ruc ~ '^\d{11}$'),
                telefono varchar(20),
                email varchar(254) NOT NULL,
                flota varchar(10) NOT NULL CHECK (flota IN ('1_4', '5_10', '11_25', '26_50', 'MAS_50')),
                plan_interes varchar(20) NOT NULL CHECK (plan_interes IN ('CUMPLIMIENTO', 'OPERACION', 'GESTION', 'NO_SABE')),
                mensaje varchar(1000),
                etapa varchar(20) NOT NULL DEFAULT 'NUEVO' CHECK (etapa IN ('NUEVO', 'CONTACTADO', 'DEMOSTRACION', 'PROPUESTA', 'CERRADO')),
                -- El consentimiento tiene que poder demostrarse: qué texto aceptó, cuándo y desde dónde (Ley 29733).
                consentimiento_texto text NOT NULL,
                consentimiento_at timestamptz NOT NULL,
                ip inet,
                created_at timestamptz NOT NULL, updated_at timestamptz NOT NULL, deleted_at timestamptz
            );
            CREATE INDEX solicitud_demo_por_etapa ON solicitud_demo (etapa, created_at DESC) WHERE deleted_at IS NULL;
            -- La página pública solo puede dejar solicitudes: ni ella ni el sistema de los clientes pueden leerlas.
            REVOKE ALL ON solicitud_demo FROM nubecarga_app;
            GRANT INSERT ON solicitud_demo TO nubecarga_app;
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE solicitud_demo');
    }
};
