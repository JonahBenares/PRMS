<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PRHead extends Model
{
    use HasFactory;
    protected $table = 'pr_head';
    protected $fillable = [
        'pr_no',
        'company_id',
        'company_name',
        'company_location_id',
        'company_location_name',
        'department_id',
        'department_name',
        'department_code',
        'date_prepared',
        'requestor_id',
        'requestor_name',
        'purpose_id',
        'purpose_name',
        'enduse_id',
        'enduse_name',
        'qualifier_id',
        'qualifier_name',
        'notes',
        'user_id',
        'status',
        'cancelled_by',
        'cancelled_date',
        'cancelled_reason',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function pr_items()
    {
        return $this->hasMany(PRItems::class, 'pr_head_id');
    }

    public function pr_signatories()
    {
        return $this->hasMany(PRSignatory::class, 'pr_head_id')->orderBy('order_no');
    }
}
