<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Agenda extends Model
{
    protected $table = 'agenda';
    protected $primaryKey = 'idagenda';
    public $timestamps = false;

    protected $fillable = [
        'fecha',
        'hora',
        'idusuarios',
        'estado',
        'idresidentes',
        'encargado'
    ];

    public function residente()
    {
        return $this->belongsTo(Residente::class, 'idresidentes', 'idresidentes');
    }
}
