<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Rider extends Model
{
       protected $guarded = [];

       public function getStatusTextAttribute()
{
    return $this->status == 0 ? 'Pending' : 'Active';
}
}
