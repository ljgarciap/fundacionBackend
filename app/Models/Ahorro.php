<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ahorro extends Model
{
    protected $table = 'ahorro';
    protected $primaryKey = 'idahorro';
    public $timestamps = false;

    protected $fillable = [
        'valorentrada',
        'valorsalida',
        'acumulado',
        'idasientosahorro',
        'diezmo'
    ];

    public function asientoahorro()
    {
        return $this->belongsTo(AsientoAhorro::class, 'idasientosahorro', 'idasientosahorro');
    }
}
