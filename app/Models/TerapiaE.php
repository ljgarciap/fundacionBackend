<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TerapiaE extends Model
{
    protected $table = 'terapiae';
    protected $primaryKey = 'idterapiae';
    public $timestamps = false;

    protected $fillable = [
        'fecha',
        'hora',
        'resumen',
        'evaluacion',
        'tecnicas',
        'tarea',
        'idresidentes',
        'idusuarios',
    ];

    protected $casts = ['fecha' => 'date:Y-m-d'];

    public function residente()
    {
        return $this->belongsTo(Residente::class, 'idresidentes', 'idresidentes');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'idusuarios', 'idusuarios');
    }
}
