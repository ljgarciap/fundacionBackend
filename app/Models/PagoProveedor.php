<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PagoProveedor extends Model
{
    protected $table = 'pagoproveedores';
    protected $primaryKey = 'idpagoproveedores';
    public $timestamps = false;

    protected $fillable = [
        'fecha',
        'valorentrada',
        'valorsalida',
        'observaciones',
        'idproveedores'
    ];

    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class, 'idproveedores', 'idproveedores');
    }
}
