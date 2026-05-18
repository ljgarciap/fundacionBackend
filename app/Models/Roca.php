<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Roca extends Model
{
    protected $table = 'roca';
    protected $primaryKey = 'idroca';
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
