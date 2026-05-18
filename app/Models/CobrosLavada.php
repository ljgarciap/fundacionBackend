<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CobrosLavada extends Model
{
    protected $table = 'cobroslavada';
    protected $primaryKey = 'idcobroslavada';
    public $timestamps = false;

    protected $fillable = [
        'diacobro',
        'valorinicial',
        'fechaabono',
        'abono',
        'nuevosaldo',
        'nomfund',
        'idresidentes'
    ];

    public function residente()
    {
        return $this->belongsTo(Residente::class, 'idresidentes', 'idresidentes');
    }
}
