<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Solicitudes de flete, viajes y a quién se asignó cada uno (docs 05, 07 y 48).
// Los tramos con odómetro, los hitos, las incidencias y los terceros se agregan con sus pantallas.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE EXTENSION IF NOT EXISTS btree_gist;

            CREATE TABLE unidad_medida (codigo varchar(10) PRIMARY KEY, nombre varchar(40) NOT NULL, orden smallint NOT NULL);
            INSERT INTO unidad_medida (codigo, nombre, orden) VALUES
                ('TM', 'Toneladas', 1), ('KG', 'Kilos', 2), ('PALLET', 'Paletas', 3), ('BULTO', 'Bultos', 4), ('M3', 'Metros cúbicos', 5), ('UNIDAD', 'Unidades', 6);
            REVOKE ALL ON unidad_medida FROM nubecarga_app;
            GRANT SELECT ON unidad_medida TO nubecarga_app;

            CREATE TABLE solicitud_flete (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                numero integer NOT NULL CHECK (numero > 0), -- correlativo de la empresa
                estado varchar(12) NOT NULL DEFAULT 'PENDIENTE' CHECK (estado IN ('PENDIENTE', 'ATENDIDA', 'ANULADA')), -- atendida: ya tiene orden de viaje
                sucursal_id uuid, -- vacía: de toda la empresa
                cliente_id uuid NOT NULL,
                ruta_id uuid NOT NULL,
                origen_ubigeo char(6) NOT NULL REFERENCES ubigeo (codigo),
                origen_direccion varchar(250),
                destino_ubigeo char(6) NOT NULL REFERENCES ubigeo (codigo),
                destino_direccion varchar(250),
                tipo_carga varchar(20) NOT NULL REFERENCES tipo_carga (codigo),
                descripcion_carga varchar(300),
                cantidad_declarada numeric(12, 3) CHECK (cantidad_declarada > 0),
                unidad_medida varchar(10) REFERENCES unidad_medida (codigo),
                peso_canonico_kg integer CHECK (peso_canonico_kg BETWEEN 1 AND 100000), -- lo calcula el servidor
                fecha_requerida date NOT NULL,
                cotizacion_id uuid, -- de la que nació: su precio es el acordado
                motivo_anulacion varchar(300),
                creada_por uuid NOT NULL,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                UNIQUE (tenant_id, numero),
                FOREIGN KEY (tenant_id, sucursal_id) REFERENCES sucursal (tenant_id, id),
                FOREIGN KEY (tenant_id, cliente_id) REFERENCES cliente (tenant_id, id),
                FOREIGN KEY (tenant_id, ruta_id) REFERENCES ruta (tenant_id, id),
                FOREIGN KEY (tenant_id, cotizacion_id) REFERENCES cotizacion (tenant_id, id),
                FOREIGN KEY (tenant_id, creada_por) REFERENCES usuario (tenant_id, id),
                CHECK ((cantidad_declarada IS NULL) = (unidad_medida IS NULL)),
                CHECK ((estado = 'ANULADA') = (motivo_anulacion IS NOT NULL))
            );
            CREATE UNIQUE INDEX solicitud_una_por_cotizacion ON solicitud_flete (tenant_id, cotizacion_id) WHERE estado <> 'ANULADA' AND deleted_at IS NULL;
            CREATE INDEX solicitud_por_fecha ON solicitud_flete (tenant_id, fecha_requerida);
            CREATE INDEX solicitud_por_cliente ON solicitud_flete (tenant_id, cliente_id);
            SELECT aislar_por_tenant('solicitud_flete');

            CREATE TABLE viaje (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                numero integer CHECK (numero > 0), -- correlativo de la empresa; se asigna al programar y nunca se repite
                estado varchar(12) NOT NULL DEFAULT 'BORRADOR' CHECK (estado IN ('BORRADOR', 'PROGRAMADO', 'EN_RUTA', 'INCIDENCIA', 'DESCARGADO', 'CERRADO', 'ANULADO')),
                sucursal_id uuid,
                solicitud_id uuid,
                cliente_id uuid NOT NULL,
                ruta_id uuid NOT NULL,
                tramo_anexo_ii_id uuid REFERENCES tramo_anexo_ii (id), -- el que tenía la ruta: después puede cambiar
                km integer NOT NULL CHECK (km > 0), -- de carretera, no los virtuales de la norma
                origen_ubigeo char(6) NOT NULL REFERENCES ubigeo (codigo),
                origen_direccion varchar(250),
                destino_ubigeo char(6) NOT NULL REFERENCES ubigeo (codigo),
                destino_direccion varchar(250),
                tipo_carga varchar(20) NOT NULL REFERENCES tipo_carga (codigo),
                descripcion_carga varchar(300),
                cantidad_declarada numeric(12, 3) CHECK (cantidad_declarada > 0),
                unidad_medida varchar(10) REFERENCES unidad_medida (codigo),
                peso_canonico_kg integer CHECK (peso_canonico_kg BETWEEN 1 AND 100000),
                vuelve_vacio boolean NOT NULL DEFAULT false, -- el regreso vacío es parte del mismo viaje
                fecha_programada timestamptz, -- salida
                fecha_fin_estimada timestamptz, -- cuando la unidad queda libre
                -- Los de ahora. El historial está en viaje_asignacion.
                vehiculo_id uuid,
                remolque_id uuid,
                conductor_id uuid,
                -- Lo que valía al programar.
                configuracion varchar(12),
                carga_util_kg integer,
                carga_util_nominal_kg integer, -- la de la norma; vacía si la combinación no figura en ella
                -- Precio sin IGV.
                origen_precio varchar(12) CHECK (origen_precio IN ('COTIZACION', 'TARIFA', 'MANUAL')),
                tarifa_id uuid,
                flete_centimos bigint CHECK (flete_centimos > 0),
                recargos jsonb NOT NULL DEFAULT '[]',
                subtotal_centimos bigint,
                moneda char(3) NOT NULL DEFAULT 'PEN' CHECK (moneda = 'PEN'),
                creado_por uuid NOT NULL,
                programado_por uuid,
                programado_en timestamptz,
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                UNIQUE (tenant_id, numero),
                FOREIGN KEY (tenant_id, sucursal_id) REFERENCES sucursal (tenant_id, id),
                FOREIGN KEY (tenant_id, solicitud_id) REFERENCES solicitud_flete (tenant_id, id),
                FOREIGN KEY (tenant_id, cliente_id) REFERENCES cliente (tenant_id, id),
                FOREIGN KEY (tenant_id, ruta_id) REFERENCES ruta (tenant_id, id),
                FOREIGN KEY (tenant_id, vehiculo_id) REFERENCES vehiculo (tenant_id, id),
                FOREIGN KEY (tenant_id, remolque_id) REFERENCES remolque (tenant_id, id),
                FOREIGN KEY (tenant_id, conductor_id) REFERENCES conductor (tenant_id, id),
                FOREIGN KEY (tenant_id, tarifa_id) REFERENCES tarifa (tenant_id, id),
                FOREIGN KEY (tenant_id, creado_por) REFERENCES usuario (tenant_id, id),
                FOREIGN KEY (tenant_id, programado_por) REFERENCES usuario (tenant_id, id),
                CHECK (fecha_fin_estimada > fecha_programada),
                CHECK ((cantidad_declarada IS NULL) = (unidad_medida IS NULL)),
                CHECK (num_nonnulls(origen_precio, flete_centimos, subtotal_centimos) IN (0, 3)),
                CHECK (subtotal_centimos >= flete_centimos),
                CHECK (CASE WHEN estado = 'BORRADOR' THEN num_nonnulls(numero, programado_por, programado_en) = 0
                    ELSE num_nonnulls(numero, programado_por, programado_en) = 3 AND deleted_at IS NULL END),
                CONSTRAINT viaje_programado_completo CHECK (estado IN ('BORRADOR', 'ANULADO') OR (
                    num_nonnulls(vehiculo_id, conductor_id, configuracion, carga_util_kg, fecha_programada, fecha_fin_estimada, peso_canonico_kg, origen_direccion, destino_direccion, flete_centimos) = 10
                    AND peso_canonico_kg <= carga_util_kg))
            );
            CREATE UNIQUE INDEX viaje_uno_por_solicitud ON viaje (tenant_id, solicitud_id) WHERE estado <> 'ANULADO' AND deleted_at IS NULL;
            CREATE INDEX viaje_por_salida ON viaje (tenant_id, fecha_programada DESC);
            CREATE INDEX viaje_por_cliente ON viaje (tenant_id, cliente_id);
            CREATE INDEX viaje_por_vehiculo ON viaje (tenant_id, vehiculo_id);
            SELECT aislar_por_tenant('viaje');

            CREATE TABLE viaje_asignacion (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenant (id),
                viaje_id uuid NOT NULL,
                vehiculo_id uuid NOT NULL,
                remolque_id uuid,
                conductor_id uuid NOT NULL,
                desde timestamptz NOT NULL,
                hasta timestamptz NOT NULL,
                activa boolean NOT NULL DEFAULT true, -- falsa si el viaje se anula: deja de ocupar
                created_at timestamptz, updated_at timestamptz, deleted_at timestamptz,
                UNIQUE (tenant_id, id),
                FOREIGN KEY (tenant_id, viaje_id) REFERENCES viaje (tenant_id, id),
                FOREIGN KEY (tenant_id, vehiculo_id) REFERENCES vehiculo (tenant_id, id),
                FOREIGN KEY (tenant_id, remolque_id) REFERENCES remolque (tenant_id, id),
                FOREIGN KEY (tenant_id, conductor_id) REFERENCES conductor (tenant_id, id),
                CHECK (hasta > desde),
                -- Nadie va en dos viajes a la vez, aunque dos personas programen en el mismo instante.
                CONSTRAINT vehiculo_en_un_viaje EXCLUDE USING gist (tenant_id WITH =, vehiculo_id WITH =, tstzrange(desde, hasta) WITH &&) WHERE (activa AND deleted_at IS NULL),
                CONSTRAINT remolque_en_un_viaje EXCLUDE USING gist (tenant_id WITH =, remolque_id WITH =, tstzrange(desde, hasta) WITH &&) WHERE (activa AND deleted_at IS NULL),
                CONSTRAINT conductor_en_un_viaje EXCLUDE USING gist (tenant_id WITH =, conductor_id WITH =, tstzrange(desde, hasta) WITH &&) WHERE (activa AND deleted_at IS NULL)
            );
            CREATE INDEX viaje_asignacion_por_viaje ON viaje_asignacion (tenant_id, viaje_id);
            SELECT aislar_por_tenant('viaje_asignacion');
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE viaje_asignacion, viaje, solicitud_flete, unidad_medida');
    }
};
