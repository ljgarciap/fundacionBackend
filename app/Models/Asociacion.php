<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Asociacion extends Model
{
    protected $table = 'asociacion';
    protected $primaryKey = 'idasociacion';
    public $timestamps = false;

    protected $fillable = ['idresidentes', 'idusuarios', 'parentesco'];
}
