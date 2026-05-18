<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Jorec extends Model
{
    protected $table = 'jorec';
    protected $primaryKey = 'idjorec';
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
