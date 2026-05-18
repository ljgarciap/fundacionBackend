<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HistorialIngreso extends Model
{
    protected $table = 'historiali';
    protected $primaryKey = 'idhistoriali';
    public $timestamps = false;

    protected $fillable = ['fechaingreso', 'fecharetiro', 'motivo', 'idresidentes'];
}
