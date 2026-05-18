<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Producto extends Model
{
    protected $table = 'productos';
    protected $primaryKey = 'idproductos';
    public $timestamps = false;

    protected $fillable = [
        'detalle',
        'valorcompra',
        'valorventa',
        'idproveedores',
        'estado'
    ];
}
