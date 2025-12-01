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

        public function setBusinessNameAttribute($value)
        {
            $this->attributes['business_name'] = ucfirst($value);
        }

        public function setBusinessAddressAttribute($value)
        {
            $this->attributes['business_address'] = ucfirst($value);
        }

        public function setBarangayAttribute($value)
        {
            $this->attributes['barangay'] = ucfirst($value);
        }

        public function setMunicipalityAttribute($value)
        {
            $this->attributes['municipality'] = ucfirst($value);
        }

        public function setProvinceAttribute($value)
        {
            $this->attributes['province'] = ucfirst($value);
        }
}
