<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Tractos, camiones y carretas (docs 05 y 48). El tracto guarda su parte de la configuración y la carreta la suya: el viaje las une.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            -- Catálogos del producto: iguales para todas las empresas y de solo lectura para la aplicación.
            -- La carga útil que fija la norma para cada combinación va aparte, con su vigencia (doc 47).
            CREATE TABLE pieza_vehicular (
                codigo varchar(5) PRIMARY KEY,
                tipo varchar(10) NOT NULL CHECK (tipo IN ('TRACTO', 'CAMION', 'CARRETA')),
                orden smallint NOT NULL,
                UNIQUE (codigo, tipo)
            );
            INSERT INTO pieza_vehicular (codigo, tipo, orden) VALUES
                ('T2', 'TRACTO', 1), ('T3', 'TRACTO', 2),
                ('C2', 'CAMION', 1), ('C3', 'CAMION', 2), ('C4', 'CAMION', 3), ('8X4', 'CAMION', 4),
                ('S1', 'CARRETA', 1), ('S2', 'CARRETA', 2), ('S3', 'CARRETA', 3), ('Se2', 'CARRETA', 4), ('Se3', 'CARRETA', 5),
                ('R2', 'CARRETA', 6), ('R3', 'CARRETA', 7), ('R4', 'CARRETA', 8),
                ('RB1', 'CARRETA', 9), ('RB2', 'CARRETA', 10), ('RB3', 'CARRETA', 11), ('B1', 'CARRETA', 12);

            CREATE TABLE tipo_carroceria (codigo varchar(20) PRIMARY KEY, nombre varchar(40) NOT NULL);
            INSERT INTO tipo_carroceria (codigo, nombre) VALUES
                ('PLATAFORMA', 'Plataforma'), ('FURGON', 'Furgón'), ('TOLVA', 'Tolva'), ('CISTERNA', 'Cisterna'),
                ('CAMA_BAJA', 'Cama baja'), ('PORTACONTENEDOR', 'Portacontenedor'), ('REFRIGERADO', 'Refrigerado'), ('BARANDAS', 'Barandas');

            REVOKE ALL ON pieza_vehicular, tipo_carroceria FROM nubecarga_app;
            GRANT SELECT ON pieza_vehicular, tipo_carroceria TO nubecarga_app;

            CREATE TABLE vehiculo (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                placa varchar(6) NOT NULL CHECK (placa ~ '^[A-Z0-9]{6}$'), -- sin guion (doc 06)
                tipo varchar(10) NOT NULL CHECK (tipo IN ('TRACTO', 'CAMION')),
                configuracion varchar(5) NOT NULL,
                carga_util_kg integer CHECK (carga_util_kg BETWEEN 1 AND 200000),
                marca varchar(60), modelo varchar(60),
                anio smallint CHECK (anio BETWEEN 1950 AND 2100),
                propio boolean NOT NULL DEFAULT true,
                estado varchar(20) NOT NULL DEFAULT 'ACTIVO' CHECK (estado IN ('ACTIVO', 'INACTIVO')),
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                FOREIGN KEY (configuracion, tipo) REFERENCES pieza_vehicular (codigo, tipo),
                CHECK (tipo = 'TRACTO' OR carga_util_kg IS NOT NULL) -- el tracto jala la carga, no la lleva encima
            );
            CREATE UNIQUE INDEX vehiculo_placa_unica ON vehiculo (tenant_id, placa) WHERE deleted_at IS NULL;
            SELECT aislar_por_tenant('vehiculo');

            CREATE TABLE remolque (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                placa varchar(6) NOT NULL CHECK (placa ~ '^[A-Z0-9]{6}$'),
                tipo varchar(10) NOT NULL DEFAULT 'CARRETA' CHECK (tipo = 'CARRETA'),
                carroceria varchar(20) NOT NULL REFERENCES tipo_carroceria (codigo),
                configuracion varchar(5) NOT NULL,
                carga_util_kg integer NOT NULL CHECK (carga_util_kg BETWEEN 1 AND 200000),
                marca varchar(60), modelo varchar(60),
                anio smallint CHECK (anio BETWEEN 1950 AND 2100),
                propio boolean NOT NULL DEFAULT true,
                estado varchar(20) NOT NULL DEFAULT 'ACTIVO' CHECK (estado IN ('ACTIVO', 'INACTIVO')),
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                FOREIGN KEY (configuracion, tipo) REFERENCES pieza_vehicular (codigo, tipo)
            );
            CREATE UNIQUE INDEX remolque_placa_unica ON remolque (tenant_id, placa) WHERE deleted_at IS NULL;
            SELECT aislar_por_tenant('remolque');
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE remolque, vehiculo, tipo_carroceria, pieza_vehicular');
    }
};
