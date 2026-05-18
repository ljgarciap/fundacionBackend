<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

use Laravel\Sanctum\HasApiTokens;

#[Fillable(['documento', 'nombres', 'apellidos', 'email', 'password', 'idroles', 'estado', 'telefono', 'expedicion', 'autorizacion'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'usuarios';
    protected $primaryKey = 'idusuarios';

    public function isSadmin(): bool
    {
        return $this->idroles == 2;
    }

    public function isPlanta(): bool
    {
        return $this->idroles == 4;
    }

    public function isCajero(): bool
    {
        return $this->idroles == 9;
    }

    public function getRoleName(): string
    {
        $roles = [
            1 => 'BDA',
            2 => 'SADMIN',
            3 => 'ADMIN',
            4 => 'PLANTA',
            5 => 'ACUDIENTE',
            6 => 'TERAPEUTA_G',
            7 => 'PRACTICANTE',
            8 => 'MINUTA',
            9 => 'CAJERO',
        ];
        return $roles[$this->idroles] ?? 'UNKNOWN';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
