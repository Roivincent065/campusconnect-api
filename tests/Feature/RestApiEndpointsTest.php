<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\ChatbotMessage;
use App\Models\Event;
use App\Models\EventRsvp;
use App\Models\Notification;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestApiEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_announcement_list_filters_active_category_and_pinned_records(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $academic = $this->createAnnouncement($student, [
            'category' => 'Academic',
            'is_pinned' => true,
        ]);
        $this->createAnnouncement($student, [
            'category' => 'Campus',
            'is_pinned' => false,
        ]);
        $this->createAnnouncement($student, [
            'category' => 'Academic',
            'expires_at' => now()->subDay(),
        ]);

        $this->asUser($student)
            ->getJson('/api/v1/announcements?category=Academic&pinned=true')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $academic->id)
            ->assertJsonPath('data.0.user.id', $student->id);
    }

    public function test_announcement_show_update_and_delete_return_expected_results(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $announcement = $this->createAnnouncement($admin);

        $this->asUser($admin)
            ->getJson("/api/v1/announcements/{$announcement->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $announcement->id)
            ->assertJsonPath('data.user.id', $admin->id);

        $this->asUser($admin)
            ->putJson("/api/v1/announcements/{$announcement->id}", [
                'title' => 'Updated title',
            ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated title');

        $this->asUser($admin)
            ->deleteJson("/api/v1/announcements/{$announcement->id}")
            ->assertOk();

        $this->asUser($admin)
            ->getJson("/api/v1/announcements/{$announcement->id}")
            ->assertNotFound();
    }

    public function test_event_list_filters_and_includes_computed_attributes(): void
    {
        $faculty = User::factory()->create(['role' => 'faculty']);
        $freeEvent = $this->createEvent($faculty, [
            'category' => 'Academic',
            'is_free' => true,
            'capacity' => 3,
        ]);
        $this->createEvent($faculty, [
            'category' => 'Campus',
            'is_free' => false,
        ]);

        $this->asUser($faculty)
            ->getJson('/api/v1/events?category=Academic&free=true')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $freeEvent->id)
            ->assertJsonPath('data.0.rsvp_count', 0)
            ->assertJsonPath('data.0.seats_available', 3)
            ->assertJsonPath('data.0.is_full', false)
            ->assertJsonPath('data.0.organizer.id', $faculty->id);
    }

    public function test_faculty_event_crud_sets_owner_and_rejects_client_controlled_fields(): void
    {
        $faculty = User::factory()->create(['role' => 'faculty']);

        $response = $this->asUser($faculty)
            ->postJson('/api/v1/events', [
                'user_id' => 999,
                'title' => 'REST API Workshop',
                'description' => 'A test event.',
                'location' => 'Auditorium',
                'date' => now()->addWeek()->toDateString(),
                'time_start' => '09:00:00',
                'time_end' => '11:00:00',
                'category' => 'Academic',
                'capacity' => 20,
                'status' => 'cancelled',
            ])
            ->assertCreated()
            ->assertJsonPath('data.user_id', $faculty->id)
            ->assertJsonPath('data.status', 'upcoming')
            ->assertJsonPath('data.is_free', true)
            ->assertJsonPath('data.rsvp_count', 0)
            ->assertJsonPath('data.seats_available', 20)
            ->assertJsonPath('data.is_full', false);

        $eventId = $response->json('data.id');
        $this->assertDatabaseHas('events', [
            'id' => $eventId,
            'user_id' => $faculty->id,
            'status' => 'upcoming',
        ]);

        $this->asUser($faculty)
            ->getJson("/api/v1/events/{$eventId}")
            ->assertOk()
            ->assertJsonPath('data.id', $eventId);

        $this->asUser($faculty)
            ->putJson("/api/v1/events/{$eventId}", ['title' => 'Updated Workshop'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Updated Workshop');

        $this->asUser($faculty)
            ->deleteJson("/api/v1/events/{$eventId}")
            ->assertOk();

        $this->asUser($faculty)
            ->getJson("/api/v1/events/{$eventId}")
            ->assertNotFound();
    }

    public function test_student_cannot_create_an_event(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $this->asUser($student)
            ->postJson('/api/v1/events', [])
            ->assertForbidden();

        $this->assertDatabaseCount('events', 0);
    }

    public function test_rsvp_rejects_duplicates_full_events_and_expired_deadlines(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $event = $this->createEvent($student, ['capacity' => 1]);

        $this->asUser($student)
            ->postJson("/api/v1/events/{$event->id}/rsvp")
            ->assertCreated()
            ->assertJsonPath('data.status', 'confirmed');

        $this->asUser($student)
            ->postJson("/api/v1/events/{$event->id}/rsvp")
            ->assertStatus(409);

        $otherStudent = User::factory()->create(['role' => 'student']);
        $this->asUser($otherStudent)
            ->postJson("/api/v1/events/{$event->id}/rsvp")
            ->assertStatus(409);

        $deadlineEvent = $this->createEvent($student, [
            'capacity' => 5,
            'registration_deadline' => now()->subDay()->toDateString(),
        ]);

        $this->asUser($otherStudent)
            ->postJson("/api/v1/events/{$deadlineEvent->id}/rsvp")
            ->assertUnprocessable();

        $this->assertDatabaseCount('event_rsvps', 1);
    }

    public function test_rsvp_returns_not_found_for_a_missing_event(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $this->asUser($student)
            ->postJson('/api/v1/events/9999/rsvp')
            ->assertNotFound();
    }

    public function test_schedule_is_user_scoped_day_filtered_and_ordered_weekdays(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $otherStudent = User::factory()->create(['role' => 'student']);
        $this->createSchedule($student, ['day' => 'Friday']);
        $this->createSchedule($student, ['day' => 'Monday', 'time_start' => '11:00:00']);
        $this->createSchedule($student, ['day' => 'Monday', 'time_start' => '08:00:00']);
        $this->createSchedule($student, ['day' => 'Tuesday', 'school_year' => '2024-2025']);
        $this->createSchedule($otherStudent, ['day' => 'Monday']);

        $response = $this->asUser($student)
            ->getJson('/api/v1/schedules')
            ->assertOk()
            ->assertJsonCount(7, 'data.weekly_schedule')
            ->assertJsonPath('data.weekly_schedule.0.day', 'Monday')
            ->assertJsonPath('data.weekly_schedule.0.classes.0.time_start', '08:00:00')
            ->assertJsonPath('data.weekly_schedule.0.classes.1.time_start', '11:00:00')
            ->assertJsonPath('data.weekly_schedule.1.day', 'Tuesday')
            ->assertJsonPath('data.weekly_schedule.1.classes', [])
            ->assertJsonPath('data.weekly_schedule.4.day', 'Friday')
            ->assertJsonCount(1, 'data.weekly_schedule.4.classes');

        $this->assertSame(3, $response->json('data.summary.total_subjects'));

        $this->asUser($student)
            ->getJson('/api/v1/schedules?day=Monday')
            ->assertOk()
            ->assertJsonCount(2, 'data.weekly_schedule.0.classes')
            ->assertJsonPath('data.weekly_schedule.1.classes', []);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->asUser($admin)
            ->getJson('/api/v1/schedules')
            ->assertOk()
            ->assertJsonCount(7, 'data.weekly_schedule')
            ->assertJsonPath('data.weekly_schedule.0.classes', []);
    }

    public function test_notification_list_filters_and_counts_the_users_unread_items(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $otherUser = User::factory()->create(['role' => 'student']);
        $unreadWarning = $this->createNotification($student, [
            'type' => 'warning',
            'is_read' => false,
        ]);
        $this->createNotification($student, [
            'type' => 'info',
            'is_read' => true,
        ]);
        $this->createNotification($otherUser, [
            'type' => 'warning',
            'is_read' => false,
        ]);

        $this->asUser($student)
            ->getJson('/api/v1/notifications?unread=true&type=warning')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonCount(1, 'data.notifications')
            ->assertJsonPath('data.notifications.0.id', $unreadWarning->id);
    }

    public function test_notification_updates_and_deletes_are_user_scoped(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $anotherUser = User::factory()->create(['role' => 'admin']);
        $notification = $this->createNotification($student);

        $this->asUser($anotherUser)
            ->getJson("/api/v1/notifications/{$notification->id}")
            ->assertNotFound();
        $this->asUser($anotherUser)
            ->patchJson("/api/v1/notifications/{$notification->id}/read")
            ->assertNotFound();
        $this->asUser($anotherUser)
            ->deleteJson("/api/v1/notifications/{$notification->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('notifications', ['id' => $notification->id]);

        $this->asUser($student)
            ->patchJson("/api/v1/notifications/{$notification->id}/read")
            ->assertOk()
            ->assertJsonPath('data.is_read', true)
            ->assertJsonPath('data.read_at', fn ($value) => $value !== null);

        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'is_read' => true,
        ]);

        $this->asUser($student)
            ->deleteJson("/api/v1/notifications/{$notification->id}")
            ->assertOk();

        $this->asUser($student)
            ->getJson("/api/v1/notifications/{$notification->id}")
            ->assertNotFound();
    }

    public function test_chatbot_persists_messages_returns_suggestions_and_scopes_history(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $otherStudent = User::factory()->create(['role' => 'student']);

        $response = $this->asUser($student)
            ->postJson('/api/v1/chatbot', [
                'message' => 'When is enrollment?',
                'conversation_id' => 'semester-planning',
            ])
            ->assertOk()
            ->assertJsonPath('data.conversation_id', 'semester-planning')
            ->assertJsonPath('data.user_message', 'When is enrollment?')
            ->assertJsonPath('data.bot_name', 'Campus');

        $this->assertNotEmpty($response->json('data.bot_response'));
        $this->assertNotEmpty($response->json('data.suggestions'));
        $this->assertDatabaseHas('chatbot_messages', [
            'id' => $response->json('data.id'),
            'user_id' => $student->id,
            'conversation_id' => 'semester-planning',
        ]);

        $this->asUser($otherStudent)
            ->postJson('/api/v1/chatbot', ['message' => 'Hello'])
            ->assertOk();

        $this->asUser($student)
            ->getJson('/api/v1/chatbot/history')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_id', $student->id);
    }

    public function test_chatbot_validates_message_and_generates_conversation_id(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $this->asUser($student)
            ->postJson('/api/v1/chatbot', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('message');

        $this->asUser($student)
            ->postJson('/api/v1/chatbot', ['message' => 'Hello'])
            ->assertOk()
            ->assertJsonPath('data.user_message', 'Hello');

        $this->assertNotEmpty(ChatbotMessage::firstOrFail()->conversation_id);
    }

    private function createAnnouncement(User $user, array $attributes = []): Announcement
    {
        return Announcement::create(array_merge([
            'user_id' => $user->id,
            'title' => 'Campus announcement',
            'body' => 'Announcement details.',
            'category' => 'Campus',
            'priority' => 'medium',
            'is_pinned' => false,
        ], $attributes));
    }

    private function createEvent(User $user, array $attributes = []): Event
    {
        return Event::create(array_merge([
            'user_id' => $user->id,
            'title' => 'Campus event',
            'description' => 'Event details.',
            'location' => 'Main campus',
            'date' => now()->addWeek()->toDateString(),
            'time_start' => '09:00:00',
            'time_end' => '11:00:00',
            'category' => 'Campus',
            'status' => 'upcoming',
            'capacity' => 10,
            'is_free' => true,
        ], $attributes));
    }

    private function createSchedule(User $user, array $attributes = []): Schedule
    {
        static $subjectNumber = 0;
        $subjectNumber++;

        return Schedule::create(array_merge([
            'user_id' => $user->id,
            'subject_code' => "IT{$subjectNumber}",
            'subject_name' => 'Mobile Computing',
            'instructor' => 'Prof. Santos',
            'room' => 'Room 101',
            'day' => 'Monday',
            'time_start' => '09:00:00',
            'time_end' => '10:30:00',
            'units' => 3,
            'semester' => '1st',
            'school_year' => '2025-2026',
        ], $attributes));
    }

    private function createNotification(User $user, array $attributes = []): Notification
    {
        static $notificationNumber = 0;
        $notificationNumber++;

        return Notification::create(array_merge([
            'user_id' => $user->id,
            'title' => "Notification {$notificationNumber}",
            'message' => 'Notification details.',
            'type' => 'info',
            'is_read' => false,
        ], $attributes));
    }
}
