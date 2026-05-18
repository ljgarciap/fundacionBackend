<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Actor extends Model
{
    protected $table = 'actores';
    protected $primaryKey = 'idactores';
    public $timestamps = false;

    protected $fillable = ['nombre'];
}
