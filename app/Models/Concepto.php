<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Concepto extends Model
{
    protected $table = 'conceptos';
    protected $primaryKey = 'idconceptos';
    public $timestamps = false;

    protected $fillable = ['nombre'];
}
