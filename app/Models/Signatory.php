<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Signatory extends Model
{
    use HasFactory;

    protected $table = 'signatories_head';

    protected $fillable = [
        'company_id',
        'company_location_id',
        'signatory_name',
        'order_no',
    ];

    protected $casts = [
        'order_no' => 'integer',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function location()
    {
        return $this->belongsTo(CompanyLocation::class, 'company_location_id');
    }

    // rows of signatories_employee (one head has many employees)
    public function signatoryEmployees()
    {
        return $this->hasMany(SignatoryEmployee::class, 'signatories_head_id');
    }

    // employees shown in this signatory's dropdown; pivot->default = 1 for the default one
    public function employees()
    {
        return $this->belongsToMany(Employees::class, 'signatories_employee', 'signatories_head_id', 'employee_id')
            ->withPivot('default')
            ->withTimestamps();
    }
}