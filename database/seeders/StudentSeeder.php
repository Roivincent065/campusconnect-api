<?php

namespace Database\Seeders;

use App\Models\Student;
use Illuminate\Database\Seeder;

class StudentSeeder extends Seeder
{
    /**
     * Seed sample student records for CampusConnect.
     */
    public function run(): void
    {
        $students = [
            [
                'name' => 'Maria Clara Santos',
                'email' => 'maria.santos@campusconnect.edu',
                'course' => 'BS Computer Science',
                'year_level' => 3,
                'student_number' => '2023-00101',
            ],
            [
                'name' => 'Juan Miguel Reyes',
                'email' => 'juan.reyes@campusconnect.edu',
                'course' => 'BS Information Technology',
                'year_level' => 2,
                'student_number' => '2024-00204',
            ],
            [
                'name' => 'Sofia Andrea Cruz',
                'email' => 'sofia.cruz@campusconnect.edu',
                'course' => 'BS Computer Engineering',
                'year_level' => 4,
                'student_number' => '2022-00089',
            ],
            [
                'name' => 'Liam Gabriel Mendoza',
                'email' => 'liam.mendoza@campusconnect.edu',
                'course' => 'BS Information Systems',
                'year_level' => 1,
                'student_number' => '2025-00312',
            ],
            [
                'name' => 'Chloe Beatrice Villanueva',
                'email' => 'chloe.villanueva@campusconnect.edu',
                'course' => 'BS Data Science',
                'year_level' => 3,
                'student_number' => '2023-00155',
            ],
        ];

        foreach ($students as $student) {
            Student::updateOrCreate(
                ['email' => $student['email']],
                $student
            );
        }
    }
}
