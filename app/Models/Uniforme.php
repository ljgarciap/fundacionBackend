<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Uniforme extends Model
{
    protected $table = 'uniformes';
    protected $primaryKey = 'iduniformes';
    public $timestamps = false;

    protected $fillable = ['fechacobro', 'nuevo', 'antiguo', 'visita', 'buzo', 'valorcobro', 'comentario', 'idresidentes'];

    public function residente()
    {
        return $this->belongsTo(Residente::class, 'idresidentes', 'idresidentes');
    }

    public function abonos()
    {
        return $this->hasMany(AbonoUniforme::class, 'iduniformes', 'iduniformes');
    }
}

