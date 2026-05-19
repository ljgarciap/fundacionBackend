<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notificacion extends Model
{
    protected $table = 'notificaciones';
    protected $primaryKey = 'idnotificaciones';
    public $timestamps = false;

    protected $fillable = [
        'titulo',
        'descripcion',
        'tipo',
        'idresidentes',
        'estado',
        'fecha_creacion',
    ];

    public function residente()
    {
        return $this->belongsTo(Residente::class, 'idresidentes', 'idresidentes');
    }
}
