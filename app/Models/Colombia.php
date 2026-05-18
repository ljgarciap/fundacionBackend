<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Colombia extends Model
{
    protected $table = 'colombia';
    protected $primaryKey = 'idcolombia';
    public $timestamps = false;

    protected $fillable = [
        'fecha',
        'concepto',
        'valorentrada',
        'valorsalida',
        'acumulado',
    ];
}
