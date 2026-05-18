<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Asiento extends Model
{
    protected $table = 'asientos';
    protected $primaryKey = 'idasientos';
    public $timestamps = false;

    protected $fillable = [
        'fecha',
        'concepto',
        'detalle',
        'idtipologia',
    ];
}
