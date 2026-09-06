<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hallazgo QA 2026-09-05 (ver docs/memory.md): AgendaController::store()/
 * index() leen y escriben `agenda.encargado`, pero esa columna nunca existió
 * en el esquema legado ni se agregó en ninguna migración anterior — crashea
 * con "Unknown column" en MySQL real cada vez que se programa una cita.
 * Se agrega la columna (permitido por CLAUDE.md: agregar columnas a tablas
 * legadas está bien, nunca renombrar/eliminar existentes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agenda', function (Blueprint $table) {
            $table->string('encargado')->nullable()->after('idresidentes');
        });
    }

    public function down(): void
    {
        Schema::table('agenda', function (Blueprint $table) {
            $table->dropColumn('encargado');
        });
    }
};
