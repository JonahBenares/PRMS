<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PRSignatory extends Model
{
    use HasFactory;
    protected $table = 'pr_signatories';
    protected $fillable = [
        'pr_head_id',
        'order_no',
        'signatory_name',
        'employee_id',
        'employee_name',
        'employee_position',
    ];

    public function pr_head()
    {
        return $this->belongsTo(PrHead::class, 'pr_head_id');
    }
}
