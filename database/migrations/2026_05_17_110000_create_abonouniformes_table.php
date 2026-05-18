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
        if (!Schema::hasTable('abonouniformes')) {
            Schema::create('abonouniformes', function (Blueprint $table) {
                $table->integer('idabonouniformes')->autoIncrement();
                $table->date('fechaabono');
                $table->integer('abono');
                $table->integer('iduniformes');

                $table->primary('idabonouniformes');
                $table->foreign('iduniformes')
                      ->references('iduniformes')
                      ->on('uniformes')
                      ->onDelete('cascade');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('abonouniformes');
    }
};
