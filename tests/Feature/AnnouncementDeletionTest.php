<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnnouncementDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_cannot_delete_their_own_announcement(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $announcement = Announcement::create([
            'user_id' => $student->id,
            'title' => 'Study group',
            'body' => 'Join us after class.',
            'category' => 'academic',
        ]);

        $this->actingAs($student)
            ->deleteJson("/api/v1/announcements/{$announcement->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('announcements', ['id' => $announcement->id]);
    }

    public function test_student_cannot_delete_another_students_announcement(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $otherStudent = User::factory()->create(['role' => 'student']);
        $announcement = Announcement::create([
            'user_id' => $otherStudent->id,
            'title' => 'Study group',
            'body' => 'Join us after class.',
            'category' => 'academic',
        ]);

        $this->actingAs($student)
            ->deleteJson("/api/v1/announcements/{$announcement->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('announcements', ['id' => $announcement->id]);
    }

    public function test_admin_can_delete_any_announcement(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'student']);
        $announcement = Announcement::create([
            'user_id' => $student->id,
            'title' => 'Study group',
            'body' => 'Join us after class.',
            'category' => 'academic',
        ]);

        $this->actingAs($admin)
            ->deleteJson("/api/v1/announcements/{$announcement->id}")
            ->assertOk();

        $this->assertDatabaseMissing('announcements', ['id' => $announcement->id]);
    }
}
