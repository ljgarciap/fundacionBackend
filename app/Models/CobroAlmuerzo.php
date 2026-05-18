<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CobroAlmuerzo extends Model
{
    protected $table = 'cobroalmuerzos';
    protected $primaryKey = 'idcobroalmuerzos';
    public $timestamps = false;

    protected $fillable = [
        'fechaventa',
        'valorinicial',
        'fechaabono',
        'abono',
        'saldo',
        'observaciones',
        'idresidentes',
    ];

    protected $casts = [
        'fechaventa'  => 'date:Y-m-d',
        'fechaabono'  => 'date:Y-m-d',
        'valorinicial' => 'integer',
        'abono'       => 'integer',
        'saldo'       => 'integer',
    ];

    public function residente()
    {
        return $this->belongsTo(Residente::class, 'idresidentes', 'idresidentes');
    }
}
