<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Permiso extends Model
{
    protected $table = 'permisos';
    protected $primaryKey = 'idpermisos';
    public $timestamps = false;

    protected $fillable = [
        'motivo',
        'fechasalida',
        'fechaingreso',
        'observaciones',
        'idresidentes',
    ];

    protected $casts = [
        'fechasalida'  => 'date:Y-m-d',
        'fechaingreso' => 'date:Y-m-d',
    ];

    public function residente()
    {
        return $this->belongsTo(Residente::class, 'idresidentes', 'idresidentes');
    }
}
