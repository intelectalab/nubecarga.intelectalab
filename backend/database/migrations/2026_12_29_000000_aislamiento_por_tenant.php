<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Segunda barrera entre empresas (doc 04). La primera es el ámbito global del ORM.
// Cada tabla con tenant_id llama en su migración a: SELECT aislar_por_tenant('tabla')
return new class extends Migration
{
    public function up(): void
    {
        // Empresa fijada por la app en la conexión. Sin empresa es NULL y no se ve ninguna fila.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION tenant_actual() RETURNS uuid
                LANGUAGE sql STABLE SET search_path = pg_catalog
                AS $$ SELECT NULLIF(current_setting('app.tenant_id', true), '')::uuid $$
        SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION aislar_por_tenant(tabla regclass) RETURNS void
                LANGUAGE plpgsql
                AS $$
                BEGIN
                    IF NOT EXISTS (
                        SELECT 1 FROM pg_attribute
                        WHERE attrelid = tabla AND attname = 'tenant_id' AND attnotnull AND NOT attisdropped
                    ) THEN
                        RAISE EXCEPTION 'La tabla % necesita una columna tenant_id que no acepte nulos', tabla;
                    END IF;
                    EXECUTE format('ALTER TABLE %s ENABLE ROW LEVEL SECURITY', tabla);
                    EXECUTE format('ALTER TABLE %s FORCE ROW LEVEL SECURITY', tabla);
                    EXECUTE format('CREATE POLICY aislamiento_por_tenant ON %s USING (tenant_id = public.tenant_actual()) WITH CHECK (tenant_id = public.tenant_actual())', tabla);
                END
                $$
        SQL);
        DB::statement('REVOKE EXECUTE ON FUNCTION aislar_por_tenant(regclass) FROM PUBLIC');

        // Debe estar siempre vacía; una prueba lo comprueba.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW tabla_sin_aislamiento AS
                SELECT c.relname AS tabla
                FROM pg_class c
                JOIN pg_attribute a ON a.attrelid = c.oid AND a.attname = 'tenant_id' AND NOT a.attisdropped
                WHERE c.relnamespace = 'public'::regnamespace AND c.relkind IN ('r', 'p')
                  AND NOT (c.relrowsecurity AND c.relforcerowsecurity
                      AND EXISTS (SELECT 1 FROM pg_policy p WHERE p.polrelid = c.oid AND p.polname = 'aislamiento_por_tenant'))
        SQL);

        // La app lee, inserta y modifica, pero no borra: las tablas operativas usan baja lógica.
        // Una tabla que de verdad necesite DELETE lo pide en su migración; los libros quitan UPDATE.
        DB::statement('GRANT USAGE ON SCHEMA public TO nubecarga_app');
        DB::statement('ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE ON TABLES TO nubecarga_app');
        DB::statement('ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT USAGE ON SEQUENCES TO nubecarga_app');
        DB::statement('REVOKE ALL ON TABLE migrations FROM nubecarga_app');
    }

    public function down(): void
    {
        DB::statement('ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE USAGE ON SEQUENCES FROM nubecarga_app');
        DB::statement('ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE SELECT, INSERT, UPDATE ON TABLES FROM nubecarga_app');
        DB::statement('REVOKE USAGE ON SCHEMA public FROM nubecarga_app');
        DB::statement('DROP VIEW tabla_sin_aislamiento');
        DB::statement('DROP FUNCTION aislar_por_tenant(regclass)');
        DB::statement('DROP FUNCTION tenant_actual()');
    }
};
