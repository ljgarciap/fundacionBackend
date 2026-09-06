<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hallazgo crítico 2026-09-06 (validación manual E2E con Playwright contra
 * el backend real, ver docs/memory.md): el formulario de Ingreso pide
 * "Tipo de Sangre/RH" como campo obligatorio y `Residente::$fillable` ya
 * incluía `tipo_sanguineo`, pero nunca existió una migración que agregara
 * esa columna a la tabla legada -- CADA envío real de Ingreso por la UI
 * crasheaba con "Unknown column 'tipo_sanguineo'". El proceso más crítico
 * del sistema estuvo roto de punta a punta sin que ningún test lo
 * detectara (los tests de backend armaban el payload a mano, sin este
 * campo). Se agrega la columna (permitido por CLAUDE.md: agregar columnas
 * a tablas legadas está bien, nunca renombrar/eliminar existentes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('residentes', function (Blueprint $table) {
            $table->string('tipo_sanguineo', 5)->nullable()->after('eps');
        });
    }

    public function down(): void
    {
        Schema::table('residentes', function (Blueprint $table) {
            $table->dropColumn('tipo_sanguineo');
        });
    }
};
