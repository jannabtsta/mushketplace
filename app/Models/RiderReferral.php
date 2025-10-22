<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RiderReferral extends Model
{
    protected $table = 'rider_referrals';
    protected $fillable = ['code', 'name'];
}
