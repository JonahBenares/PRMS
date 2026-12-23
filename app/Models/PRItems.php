<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PRItems extends Model
{
     use HasFactory;
    protected $table = 'pr_items';
    protected $fillable = [
        'pr_head_id',
        'qty',
        'item_id',
        'item_variant_id',
        'item_description',
        'uom',
        'type',
        'model',
        'part_no',
        'part_no_semt',
        'part_no_nkk',
        'part_no_niigata',
        'size',
        'color',
        'material',
        'rating',
        'other_specs',
        'other_description',
        'wh_stocks',
        'date_needed',
        'img1',
        'img2',
        'img3',
        'status',
        'cancelled_by',
        'cancelled_date',
        'cancelled_reason',
    ];

    public function pr_head()
    {
        return $this->belongsTo(PrHead::class, 'pr_head_id');
    }
}
