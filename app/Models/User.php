<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
 
    use HasRoles, HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */

    protected $table = 'users';
    protected $primaryKey = 'user_id';
    protected $guarded = [];

     // Relationships (optional, keep if you’ll use them)
    public function consumer() { return $this->hasOne(Consumer::class, 'consumer_id'); }
    public function farmer() { return $this->hasOne(Farmer::class, 'farmer_id'); }
    public function rider() { return $this->hasOne(Rider::class, 'rider_id'); }
    public function admin() { return $this->hasOne(Admin::class, 'admin_id'); }
    public function loginLogs() { return $this->hasMany(LoginLog::class, 'user_id'); }
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
