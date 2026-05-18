<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Practicante extends Model
{
    protected $table = 'practicantes';
    protected $primaryKey = 'idpracticantes';
    public $timestamps = false;

    protected $fillable = [
        'documentop',
        'nombresp',
        'apellidosp',
        'telefono',
        'email',
        'eps',
        'estado',
        'universidad',
        'carrera',
        'semestre',
        'fechanacimiento',
    ];

    protected $casts = [
        'fechanacimiento' => 'date:Y-m-d',
    ];
}
