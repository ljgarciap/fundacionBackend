<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AbonoPension extends Model
{
    protected $table = 'abonopensiones';
    protected $primaryKey = 'idabonopensiones';
    public $timestamps = false; // Existing table doesn't have timestamps by default

    protected $fillable = [
        'valorinicial',
        'fechaabono',
        'abono',
        'comentario',
        'idcobrospension',
    ];
}
