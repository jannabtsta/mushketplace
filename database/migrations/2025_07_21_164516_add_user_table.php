<?php

use App\Models\User;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        User::create(
            [
                'email' => 'bonjourdeguzman@gmail.com',
                'password' => Hash::make('password'),
                'first_name' => 'Bonjour',
                'last_name' => 'Guzman',
                'status' => 1,
            ],
        );

        $role =  Role::create(['name' => 'Admin']);
        Role::create(['name' => 'Farmer']);
        Role::create(['name' => 'Rider']);
        Role::create(['name' => 'User']);

        $permission = [
            'Show Maintenance',
            'Update Maintenance',
            'Create Maintenance',
            'Delete Maintenance',
        ];

        foreach ($permission as $value) {
            Permission::create(['name' => $value]);
        }
        $perm = Permission::pluck('id', 'id')->all();
        $role->syncPermissions($perm);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
