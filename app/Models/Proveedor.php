<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Proveedor extends Model
{
    protected $table = 'proveedores';
    protected $primaryKey = 'idproveedores';
    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'estado'
    ];

    public function pedidos()
    {
        return $this->hasMany(Pedido::class, 'idproveedores', 'idproveedores');
    }

    public function pagos()
    {
        return $this->hasMany(PagoProveedor::class, 'idproveedores', 'idproveedores');
    }
}
