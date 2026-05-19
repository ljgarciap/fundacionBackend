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
        if (!Schema::hasTable('bitacora')) {
            Schema::create('bitacora', function (Blueprint $table) {
                $table->integer('id')->autoIncrement();
                $table->integer('user_id')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('method', 10);
                $table->text('url');
                $table->longText('request_body')->nullable();
                $table->integer('response_status');
                $table->longText('response_body')->nullable();
                $table->timestamps();

                $table->primary('id');
                $table->foreign('user_id')
                      ->references('idusuarios')
                      ->on('usuarios')
                      ->onDelete('set null');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bitacora');
    }
};
