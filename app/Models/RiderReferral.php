<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RiderReferral extends Model
{
    // NOTE: Rider self-registration has been removed (riders are invited by admin).
    // This model is currently unused and can be deleted later after confirming no references remain.
    protected $table = 'rider_referrals';
    protected $fillable = ['code', 'name'];
}
