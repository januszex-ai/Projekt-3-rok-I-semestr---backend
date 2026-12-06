<?php

namespace Tests\Unit\Http\Middleware;

use App\Enums\UserRole;
use App\Http\Middleware\EnsureUserHasRole;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use ValueError;

class EnsureUserHasRoleTest extends TestCase
{
    private function handle(?User $user, string ...$roles): Response
    {
        $request = Request::create('/test');
        $request->setUserResolver(fn () => $user);

        /** @var Response */
        return (new EnsureUserHasRole)->handle($request, fn () => new Response('passed'), ...$roles);
    }

    private function user(UserRole $role, bool $active = true): User
    {
        $user = new User;
        $user->role = $role;
        $user->is_active = $active;

        return $user;
    }

    public function test_staff_roles_pass_the_staff_gate(): void
    {
        $this->assertSame('passed', $this->handle($this->user(UserRole::Officer), 'officer', 'admin')->getContent());
        $this->assertSame('passed', $this->handle($this->user(UserRole::Admin), 'officer', 'admin')->getContent());
    }

    public function test_resident_is_forbidden_on_staff_routes(): void
    {
        try {
            $this->handle($this->user(UserRole::Resident), 'officer', 'admin');
            $this->fail('Expected 403');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_officer_is_forbidden_on_admin_routes(): void
    {
        try {
            $this->handle($this->user(UserRole::Officer), 'admin');
            $this->fail('Expected 403');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_inactive_staff_is_forbidden(): void
    {
        try {
            $this->handle($this->user(UserRole::Admin, active: false), 'admin');
            $this->fail('Expected 403');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
            $this->assertSame('Your account is inactive.', $e->getMessage());
        }
    }

    public function test_guest_is_unauthenticated(): void
    {
        $this->expectException(AuthenticationException::class);

        $this->handle(null, 'officer', 'admin');
    }

    public function test_unknown_role_in_route_definition_fails_loudly(): void
    {
        $this->expectException(ValueError::class);

        $this->handle($this->user(UserRole::Admin), 'oficer');
    }
}
