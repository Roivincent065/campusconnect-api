<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_a_student_with_a_scoped_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Test Student',
            'email' => 'student@example.test',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
            'student_id' => '2025-00001',
            'role' => 'admin',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user.role', 'student')
            ->assertJsonMissingPath('data.user.password');

        $user = User::where('email', 'student@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('SecurePass123!', $user->password));
        $this->assertSame([
            'announcements:read',
            'events:read',
            'events:rsvp',
            'schedule:read',
            'notifications:read',
            'notifications:write',
            'chatbot:use',
        ], $user->tokens()->firstOrFail()->abilities);
    }

    public function test_registration_validates_unique_email_and_confirmed_password(): void
    {
        User::factory()->create(['email' => 'taken@example.test']);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Test Student',
            'email' => 'taken@example.test',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'incorrect',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_issues_abilities_for_the_users_role(): void
    {
        $roleAbilities = [
            'faculty' => [
                'announcements:read',
                'events:read',
                'events:write',
                'notifications:read',
                'notifications:write',
                'chatbot:use',
            ],
            'admin' => ['*'],
        ];

        foreach ($roleAbilities as $role => $expectedAbilities) {
            $user = User::factory()->create([
                'email' => "{$role}@example.test",
                'password' => Hash::make('SecurePass123!'),
                'role' => $role,
            ]);

            $this->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'SecurePass123!',
            ])->assertOk();

            $this->assertSame($expectedAbilities, $user->tokens()->firstOrFail()->abilities);
        }
    }

    public function test_login_replaces_old_tokens_and_returns_generic_invalid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'student@example.test',
            'password' => Hash::make('SecurePass123!'),
            'role' => 'student',
        ]);
        $oldToken = $user->createToken('old-device')->plainTextToken;

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'student@example.test',
            'password' => 'SecurePass123!',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.user.email', 'student@example.test')
            ->assertJsonMissingPath('data.user.password');
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->withToken($oldToken)->getJson('/api/v1/auth/me')->assertUnauthorized();

        $wrongPassword = $this->postJson('/api/v1/auth/login', [
            'email' => 'student@example.test',
            'password' => 'wrong-password',
        ]);
        $unknownEmail = $this->postJson('/api/v1/auth/login', [
            'email' => 'missing@example.test',
            'password' => 'wrong-password',
        ]);

        $wrongPassword->assertUnauthorized();
        $unknownEmail->assertUnauthorized();
        $this->assertSame(
            $wrongPassword->json('message'),
            $unknownEmail->json('message')
        );
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $currentToken = $user->createToken('current-device')->plainTextToken;
        $otherToken = $user->createToken('other-device')->plainTextToken;

        $this->withToken($currentToken)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 1);
        Auth::forgetGuards();
        $this->withToken($currentToken)->getJson('/api/v1/auth/me')->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($otherToken)->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_logout_all_revokes_every_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('current-device')->plainTextToken;
        $user->createToken('other-device');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout-all')
            ->assertOk()
            ->assertJsonPath('message', 'Logged out from 2 device(s) successfully.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_unauthenticated_api_request_returns_401_without_accept_header(): void
    {
        $this->get('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_profile_can_be_updated_without_exposing_the_password(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        $token = $user->createToken('mobile', ['*'])->plainTextToken;

        $this->withToken($token)
            ->putJson('/api/v1/auth/profile', [
                'name' => 'Updated Student',
                'student_id' => '2025-99999',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Updated Student')
            ->assertJsonPath('data.student_id', '2025-99999')
            ->assertJsonMissingPath('data.password');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Updated Student',
            'student_id' => '2025-99999',
        ]);
    }

    public function test_student_token_cannot_write_announcements_even_with_broad_abilities(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $token = $student->createToken('over-scoped', ['*'])->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/announcements', [
                'title' => 'Unauthorized announcement',
                'body' => 'This must not be created.',
                'category' => 'campus',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_only_students_can_rsvp_or_view_schedules(): void
    {
        $faculty = User::factory()->create(['role' => 'faculty']);
        $token = $faculty->createToken('faculty')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/events/1/rsvp')
            ->assertForbidden();
        $this->withToken($token)
            ->getJson('/api/v1/schedules')
            ->assertForbidden();
    }

    public function test_tokens_expire_after_the_configured_sanctum_lifetime(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('mobile')->plainTextToken;

        $this->assertSame(43200, config('sanctum.expiration'));

        $this->travel(config('sanctum.expiration') + 1)->minutes();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
