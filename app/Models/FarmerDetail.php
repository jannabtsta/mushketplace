<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FarmerDetail extends Model
{
        /**
         * Explicit mass-assignable fields for FarmerDetail
         */
        protected $fillable = [
                'user_id',
                'business_harvested_day',
                'business_name',
                'business_address',
                'barangay',
                'municipality',
                'province',
                'business_contact_no',
                'min_qty',
                'max_qty',
        ];
}
