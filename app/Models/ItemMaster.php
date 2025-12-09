<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ItemMaster extends Model
{
    protected $guarded = [];
    protected $fillable = [
        'name',
        'variant',
        'farmer_price',
        'selling_price',
        'variant_image_path'
    ];
}
