<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Stock extends Model
{
     protected $guarded = [];

     // add relation to item master (expects item_id column on stocks)
     public function itemMaster()
     {
         return $this->belongsTo(\App\Models\ItemMaster::class, 'item_id');
     }

     // add relation to farmer details (expects farmer_id column on stocks)
     public function farmer()
     {
         return $this->belongsTo(\App\Models\FarmerDetail::class, 'farmer_id');
     }
}
