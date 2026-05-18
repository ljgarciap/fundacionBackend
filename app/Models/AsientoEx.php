<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AsientoEx extends Model
{
    protected $table = 'asientosex';
    protected $primaryKey = 'idasientosex';
    public $timestamps = false;

    protected $fillable = [
        'fecha',
        'concepto',
        'detalle',
        'idtipologia',
    ];

    public function externa()
    {
        return $this->hasOne(Externa::class, 'idasientosex', 'idasientosex');
    }
}
