<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// El SCTR suele ser una póliza de varios conductores: el archivo se guarda una vez y cada uno tiene su registro.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE documento_adjunto DROP CONSTRAINT documento_adjunto_ruta_s3_key;
            CREATE UNIQUE INDEX archivo_de_un_solo_documento ON documento_adjunto (ruta_s3) WHERE tipo <> 'SCTR';
            CREATE UNIQUE INDEX archivo_una_vez_por_titular ON documento_adjunto (tenant_id, ruta_s3, entidad_id);
        SQL);
    }

    /** Si ya hay pólizas compartidas, la base se niega a deshacer en vez de perder a quiénes cubren. */
    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP INDEX archivo_una_vez_por_titular;
            DROP INDEX archivo_de_un_solo_documento;
            ALTER TABLE documento_adjunto ADD CONSTRAINT documento_adjunto_ruta_s3_key UNIQUE (ruta_s3);
        SQL);
    }
};
