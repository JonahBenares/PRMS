<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ItemVariants extends Model
{
    use HasFactory;
    protected $table = 'item_Variants';
    protected $fillable = [
        'item_id',
        'variant_item_code',
        'type',
        'model',
        'part_no',
        'model',
        'size',
        'color',
        'material',
        'rating',
        'other_specs',
        'uom',
        'img1',
        'img2',
        'img3',
        'is_approved',
        'approved_by',
        'approved_date',
    ];

    public function items(){
        return $this->belongsTo(Items::class, 'item_id');
    }
}
