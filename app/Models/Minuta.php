<?php
	
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Minuta extends Model
{
    protected $table = 'minutas';
    protected $primaryKey = 'idminutas';
    public $timestamps = false;

    protected $fillable = [
        'fecha',
        'visitante',
        'cedula',
        'asunto',
        'idresidentes'
    ];

    public function residente()
    {
        return $this->belongsTo(Residente::class, 'idresidentes', 'idresidentes');
    }
}
