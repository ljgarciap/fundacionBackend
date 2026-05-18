<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pedido extends Model
{
    protected $table = 'pedidos';
    protected $primaryKey = 'idpedidos';
    public $timestamps = false;

    protected $fillable = [
        'fecha',
        'documento',
        'valor',
        'observaciones',
        'idproveedores'
    ];

    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class, 'idproveedores', 'idproveedores');
    }

    public function items()
    {
        return $this->hasMany(DetallePedido::class, 'idpedidos', 'idpedidos');
    }
}
