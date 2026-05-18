<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HistorialMedico extends Model
{
    protected $table = 'historialm';
    protected $primaryKey = 'idhistorialm';
    public $timestamps = false;

    protected $fillable = [
        'enfermedades',
        'fechaexamen',
        'estadosalud',
        'vacunas',
        'diagnosis',
        'medicamentos',
        'alergias',
        'hospitalizado',
        'descripcion',
        'idresidentes',
    ];
}
