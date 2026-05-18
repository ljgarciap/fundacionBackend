<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AbonoUniforme extends Model
{
    protected $table = 'abonouniformes';
    protected $primaryKey = 'idabonouniformes';
    public $timestamps = false;

    protected $fillable = [
        'fechaabono',
        'abono',
        'iduniformes'
    ];

    public function uniforme()
    {
        return $this->belongsTo(Uniforme::class, 'iduniformes', 'iduniformes');
    }
}
