<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SignatoryEmployee extends Model
{
    use HasFactory;

    protected $table = 'signatories_employee';

    protected $fillable = [
        'signatories_head_id',
        'employee_id',
        'default',
    ];

    public function head()
    {
        return $this->belongsTo(Signatory::class, 'signatories_head_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employees::class, 'employee_id');
    }
}
