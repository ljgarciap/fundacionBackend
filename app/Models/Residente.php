<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Residente extends Model
{
    protected $table = 'residentes';
    protected $primaryKey = 'idresidentes';
    public $timestamps = false;

    protected $fillable = [
        'documentor',
        'expedicionr',
        'fechanacimiento',
        'nombresr',
        'apellidosr',
        'telefono',
        'celular',
        'profesion',
        'email',
        'estado',
        'direccionf',
        'ciudad',
        'estudios',
        'estadocivil',
        'conyuge',
        'tipodocumento',
        'eps',
        'padre',
        'madre',
        'nomfund',
        'tipo_sanguineo',
    ];
    public function acudientes()
    {
        return $this->belongsToMany(User::class, 'asociacion', 'idresidentes', 'idusuarios')
            ->withPivot('parentesco');
    }

    public function historial()
    {
        return $this->hasOne(Historial::class, 'idresidentes', 'idresidentes');
    }

    public function historialMedico()
    {
        return $this->hasOne(HistorialMedico::class, 'idresidentes', 'idresidentes');
    }

    public function cobrospension()
    {
        return $this->hasOne(CobroPension::class, 'idresidentes', 'idresidentes');
    }

    public function uniforme()
    {
        return $this->hasOne(Uniforme::class, 'idresidentes', 'idresidentes');
    }

    public function lavadas()
    {
        return $this->hasMany(CobrosLavada::class, 'idresidentes', 'idresidentes');
    }
}

