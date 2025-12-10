<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FarmerDetail extends Model
{
    use HasFactory;

    protected $table = 'farmer_details';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'business_name',
        'business_address',
        'barangay',
        'municipality',
        'province',
        'business_contact_no',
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
