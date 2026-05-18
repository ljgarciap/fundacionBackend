<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Externa extends Model
{
    protected $table = 'externa';
    protected $primaryKey = 'idexterna';
    public $timestamps = false;

    protected $fillable = [
        'valorentrada',
        'valorsalida',
        'acumulado',
        'idasientosex',
    ];

    public function asiento()
    {
        return $this->belongsTo(AsientoEx::class, 'idasientosex', 'idasientosex');
    }
}
