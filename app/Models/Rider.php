<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Rider extends Model
{
    protected $table = 'riders';
    protected $primaryKey = 'rider_id';
    
    protected $fillable = [
        'user_id',
        'vehicle_type',
        'vehicle_model',
        'vehicle_color',
        'vehicle_capacity_kilo',
        'available_capacity_kilo',
        'license_no',
        'status',
        'ref_code'
    ];

    // Relationship to User
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function getStatusTextAttribute()
{
    return $this->status == 0 ? 'Pending' : 'Active';
}
}
