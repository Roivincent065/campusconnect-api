<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnnouncementCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_create_an_announcement(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $response = $this->actingAs($student)->postJson('/api/v1/announcements', [
            'title' => 'Study group',
            'body' => 'Join us after class.',
            'category' => 'academic',
            'user_id' => 999,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user_id', $student->id);

        $this->assertDatabaseHas('announcements', [
            'title' => 'Study group',
            'user_id' => $student->id,
        ]);
        $this->assertDatabaseMissing('announcements', ['user_id' => 999]);
    }

    public function test_admin_can_still_create_an_announcement(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->postJson('/api/v1/announcements', [
            'title' => 'Campus update',
            'body' => 'The library is open late.',
            'category' => 'campus',
        ])->assertCreated();

        $this->assertDatabaseHas('announcements', [
            'title' => 'Campus update',
            'user_id' => $admin->id,
        ]);
    }

    public function test_faculty_cannot_create_an_announcement(): void
    {
        $faculty = User::factory()->create(['role' => 'faculty']);

        $this->actingAs($faculty)->postJson('/api/v1/announcements', [
            'title' => 'Faculty post',
            'body' => 'This should be rejected.',
            'category' => 'campus',
        ])->assertForbidden();

        $this->assertDatabaseCount('announcements', 0);
    }
}
