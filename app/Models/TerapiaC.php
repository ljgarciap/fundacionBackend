<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TerapiaC extends Model
{
    protected $table = 'terapiac';
    protected $primaryKey = 'idterapiac';
    public $timestamps = false;

    protected $fillable = [
        'fecha',
        'colider',
        'fallas',
        'observaciones',
        'ayudas',
        'idresidentes',
    ];

    protected $casts = ['fecha' => 'date:Y-m-d'];

    public function residente()
    {
        return $this->belongsTo(Residente::class, 'idresidentes', 'idresidentes');
    }
}
