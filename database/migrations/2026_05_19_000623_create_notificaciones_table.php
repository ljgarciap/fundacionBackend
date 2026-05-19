<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('notificaciones')) {
            Schema::create('notificaciones', function (Blueprint $table) {
                $table->integer('idnotificaciones')->autoIncrement();
                $table->string('titulo', 255);
                $table->text('descripcion');
                $table->string('tipo', 50)->default('warning');
                $table->integer('idresidentes')->nullable();
                $table->char('estado', 1)->default('A');
                $table->timestamp('fecha_creacion')->useCurrent();

                $table->primary('idnotificaciones');
                $table->foreign('idresidentes')
                      ->references('idresidentes')
                      ->on('residentes')
                      ->onDelete('cascade');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notificaciones');
    }
};
