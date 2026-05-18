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
        if (!Schema::hasTable('cobroslavada')) {
            Schema::create('cobroslavada', function (Blueprint $table) {
                $table->integer('idcobroslavada')->autoIncrement();
                $table->date('diacobro');
                $table->integer('valorinicial');
                $table->date('fechaabono')->nullable();
                $table->integer('abono')->default(0);
                $table->integer('nuevosaldo');
                $table->string('nomfund', 255)->default('');
                $table->integer('idresidentes');

                $table->primary('idcobroslavada');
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
        Schema::dropIfExists('cobroslavada');
    }
};
