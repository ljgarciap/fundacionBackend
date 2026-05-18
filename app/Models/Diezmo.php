<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Diezmo extends Model
{
    protected $table = 'diezmos';
    protected $primaryKey = 'iddiezmos';
    public $timestamps = false;

    protected $fillable = [
        'valorentrada',
        'valorsalida',
        'acumulado',
        'idasientos',
    ];

    public function asiento()
    {
        return $this->belongsTo(Asiento::class, 'idasientos', 'idasientos');
    }
}
