<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */

// database/seeders/DatabaseSeeder.php 
public function run(): void { 
    $this->call([ 
        UserSeeder::class, 
        AnnouncementSeeder::class, 
        EventSeeder::class, 
        ScheduleSeeder::class, 
        NotificationSeeder::class,
        StudentSeeder::class,
    ]); 
} 
}
