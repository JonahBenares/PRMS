<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Employees extends Authenticatable
{
    use HasFactory, HasApiTokens;

    protected $table = 'employees';
    protected $primaryKey = 'id';

    protected $fillable = [
        'employee_name',
        'position',
        'department_id',
        'department_name',
        'username',
        'email',
        'role',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];
}