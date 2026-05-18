<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Colpatria extends Model
{
    protected $table = 'colpatria';
    protected $primaryKey = 'idcolpatria';
    public $timestamps = false;

    protected $fillable = [
        'fecha',
        'concepto',
        'valorentrada',
        'valorsalida',
        'acumulado',
    ];
}
