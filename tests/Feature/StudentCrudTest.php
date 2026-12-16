<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentCrudTest extends TestCase
{
    use RefreshDatabase;

    private function authenticateUser(): User
    {
        $user = User::factory()->create(['role' => 'student']);
        Sanctum::actingAs($user, ['*']);

        return $user;
    }

    public function test_unauthenticated_requests_return_401(): void
    {
        $this->getJson('/api/students')->assertStatus(401);
        $this->postJson('/api/students', [])->assertStatus(401);
        $this->getJson('/api/students/1')->assertStatus(401);
        $this->putJson('/api/students/1', [])->assertStatus(401);
        $this->deleteJson('/api/students/1')->assertStatus(401);
    }

    public function test_index_returns_paginated_students_and_caps_per_page_at_50(): void
    {
        $this->authenticateUser();

        for ($i = 1; $i <= 55; $i++) {
            Student::create([
                'name' => "Student {$i}",
                'email' => "student{$i}@campusconnect.edu",
                'course' => 'BS Computer Science',
                'year_level' => ($i % 4) + 1,
                'student_number' => sprintf('2025-%05d', $i),
            ]);
        }

        $response = $this->getJson('/api/students?per_page=100');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'name', 'email', 'course', 'year_level', 'student_number', 'created_at', 'updated_at'],
                ],
                'links',
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.per_page', 50)
            ->assertJsonPath('meta.total', 55);

        $this->assertCount(50, $response->json('data'));
    }

    public function test_index_supports_search_across_fields(): void
    {
        $this->authenticateUser();

        Student::create([
            'name' => 'Maria Clara',
            'email' => 'maria@campusconnect.edu',
            'course' => 'BS Computer Science',
            'year_level' => 3,
            'student_number' => '2023-0001',
        ]);

        Student::create([
            'name' => 'Juan Dela Cruz',
            'email' => 'juan@campusconnect.edu',
            'course' => 'BS Information Technology',
            'year_level' => 2,
            'student_number' => '2024-0002',
        ]);

        $response = $this->getJson('/api/students?search=Maria');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'maria@campusconnect.edu');

        $byCourse = $this->getJson('/api/students?search=Information');
        $byCourse->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Juan Dela Cruz');
    }

    public function test_store_creates_student_and_returns_201_with_iso8601_timestamps(): void
    {
        $this->authenticateUser();

        $payload = [
            'name' => 'Elena Reyes',
            'email' => 'elena.reyes@campusconnect.edu',
            'course' => 'BS Computer Science',
            'year_level' => 2,
            'student_number' => '2024-00777',
        ];

        $response = $this->postJson('/api/students', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('data.name', 'Elena Reyes')
            ->assertJsonPath('data.email', 'elena.reyes@campusconnect.edu')
            ->assertJsonPath('data.course', 'BS Computer Science')
            ->assertJsonPath('data.year_level', 2)
            ->assertJsonPath('data.student_number', '2024-00777');

        $createdAt = $response->json('data.created_at');
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $createdAt);

        $this->assertDatabaseHas('students', ['email' => 'elena.reyes@campusconnect.edu']);
    }

    public function test_store_validates_fields_and_returns_422(): void
    {
        $this->authenticateUser();

        Student::create([
            'name' => 'Existing Student',
            'email' => 'existing@campusconnect.edu',
            'course' => 'BSIT',
            'year_level' => 1,
            'student_number' => '2025-99999',
        ]);

        $response = $this->postJson('/api/students', [
            'name' => '',
            'email' => 'existing@campusconnect.edu',
            'course' => '',
            'year_level' => 10,
            'student_number' => '2025-99999',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'course', 'year_level', 'student_number']);
    }

    public function test_show_returns_single_student(): void
    {
        $this->authenticateUser();

        $student = Student::create([
            'name' => 'Carlos Mendoza',
            'email' => 'carlos@campusconnect.edu',
            'course' => 'BSCS',
            'year_level' => 4,
            'student_number' => '2022-00404',
        ]);

        $this->getJson("/api/students/{$student->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $student->id)
            ->assertJsonPath('data.name', 'Carlos Mendoza');
    }

    public function test_update_modifies_student_and_ignores_own_unique_values(): void
    {
        $this->authenticateUser();

        $student = Student::create([
            'name' => 'Original Name',
            'email' => 'same@campusconnect.edu',
            'course' => 'BSCS',
            'year_level' => 1,
            'student_number' => '2025-00111',
        ]);

        $response = $this->putJson("/api/students/{$student->id}", [
            'name' => 'Updated Name',
            'email' => 'same@campusconnect.edu',
            'course' => 'BS Software Engineering',
            'year_level' => 3,
            'student_number' => '2025-00111',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'Updated Name')
            ->assertJsonPath('data.course', 'BS Software Engineering')
            ->assertJsonPath('data.year_level', 3);

        $this->assertDatabaseHas('students', [
            'id' => $student->id,
            'name' => 'Updated Name',
            'year_level' => 3,
        ]);
    }

    public function test_destroy_deletes_student_and_returns_204(): void
    {
        $this->authenticateUser();

        $student = Student::create([
            'name' => 'Delete Me',
            'email' => 'delete@campusconnect.edu',
            'course' => 'BSIT',
            'year_level' => 2,
            'student_number' => null,
        ]);

        $this->deleteJson("/api/students/{$student->id}")
            ->assertStatus(204);

        $this->assertDatabaseMissing('students', ['id' => $student->id]);
    }
}
