<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DetallePedido extends Model
{
    protected $table = 'detallepedido';
    protected $primaryKey = 'iddetallepedido';
    public $timestamps = false;

    protected $fillable = [
        'idproductos',
        'cantidad',
        'valor',
        'idpedidos'
    ];

    public function pedido()
    {
        return $this->belongsTo(Pedido::class, 'idpedidos', 'idpedidos');
    }

    public function producto()
    {
        return $this->belongsTo(Producto::class, 'idproductos', 'idproductos');
    }
}
