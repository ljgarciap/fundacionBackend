<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Validacion extends Model
{
    protected $table = 'validacion';
    protected $primaryKey = 'idvalidacion';
    public $timestamps = false;

    protected $fillable = ['password', 'idusuarios'];
}
