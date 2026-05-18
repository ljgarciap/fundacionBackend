<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AsientoAhorro extends Model
{
    protected $table = 'asientosahorro';
    protected $primaryKey = 'idasientosahorro';
    public $timestamps = false;

    protected $fillable = [
        'fecha',
        'concepto',
        'detalle',
        'idtipologia'
    ];

    public function ahorro()
    {
        return $this->hasOne(Ahorro::class, 'idasientosahorro', 'idasientosahorro');
    }
}
