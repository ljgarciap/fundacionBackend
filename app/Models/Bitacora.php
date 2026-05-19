<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Bitacora extends Model
{
    protected $table = 'bitacora';

    protected $fillable = [
        'user_id',
        'ip_address',
        'method',
        'url',
        'request_body',
        'response_status',
        'response_body',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'idusuarios');
    }
}
