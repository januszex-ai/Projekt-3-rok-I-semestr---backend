<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;

class RegisterTest extends AuthTestCase
{
    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Anna Nowak',
            'email' => 'anna@example.com',
            'password' => 'Secret-pass-1',
            'password_confirmation' => 'Secret-pass-1',
        ], $overrides);
    }

    public function test_guest_can_register_and_is_signed_in(): void
    {
        Event::fake([Registered::class]);

        $response = $this->postJson('/api/v1/auth/register', $this->payload(['email' => '  Anna@Example.COM ']));

        $user = User::query()->where('email', 'anna@example.com')->firstOrFail();
        $response->assertCreated()->assertExactJson(['data' => [
            'id' => $user->id,
            'name' => 'Anna Nowak',
            'email' => 'anna@example.com',
            'role' => 'resident',
        ]]);
        $this->assertTrue(Hash::check('Secret-pass-1', $user->password));
        $this->assertTrue($user->is_active);
        $this->assertAuthenticatedAs($user, 'web');
        Event::assertDispatched(Registered::class, fn (Registered $event) => $event->user->is($user));
    }

    public function test_registration_cannot_choose_role_or_account_state(): void
    {
        $this->postJson('/api/v1/auth/register', $this->payload(['role' => 'admin', 'is_active' => false, 'google_id' => '123']))
            ->assertCreated()
            ->assertJsonPath('data.role', 'resident');

        $this->assertDatabaseHas('users', ['email' => 'anna@example.com', 'role' => 'resident', 'is_active' => true, 'google_id' => null]);
    }

    public function test_email_must_be_unique_case_insensitively(): void
    {
        User::factory()->create(['email' => 'anna@example.com']);

        $this->postJson('/api/v1/auth/register', $this->payload(['email' => 'ANNA@example.com']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertGuest('web');
        $this->assertSame(1, User::query()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'missing name' => [['name' => ''], 'name'],
            'name too long' => [['name' => str_repeat('a', 256)], 'name'],
            'missing email' => [['email' => ''], 'email'],
            'invalid email' => [['email' => 'not-an-email'], 'email'],
            'missing password' => [['password' => '', 'password_confirmation' => ''], 'password'],
            'password too short' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
            'password not confirmed' => [['password_confirmation' => 'Different-pass-1'], 'password'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_input_is_rejected(array $overrides, string $field): void
    {
        $this->postJson('/api/v1/auth/register', $this->payload($overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('users', 0);
        $this->assertGuest('web');
    }

    public function test_request_from_a_non_frontend_origin_gets_400(): void
    {
        $this->withHeaders(['Origin' => 'http://evil.example', 'Referer' => 'http://evil.example/'])
            ->postJson('/api/v1/auth/register', $this->payload())
            ->assertStatus(400);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_new_account_is_a_resident(): void
    {
        $this->postJson('/api/v1/auth/register', $this->payload())->assertCreated();

        $this->assertSame(UserRole::Resident, User::query()->sole()->role);
    }
}
