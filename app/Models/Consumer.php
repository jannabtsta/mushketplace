<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Consumer extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'delivery_address',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
