<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CobroPension extends Model
{
    protected $table = 'cobrospension';
    protected $primaryKey = 'idcobrospension';
    public $timestamps = false;

    protected $fillable = [
        'diacobro',
        'valorcobro',
        'idresidentes',
    ];

    public function residente()
    {
        return $this->belongsTo(Residente::class, 'idresidentes', 'idresidentes');
    }
}
