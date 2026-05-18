<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EfectivoRobert extends Model
{
    protected $table = 'efectivorobert';
    protected $primaryKey = 'idefectivorobert';
    public $timestamps = false;

    protected $fillable = [
        'fecha',
        'concepto',
        'valorentrada',
        'valorsalida',
        'acumulado',
    ];
}
