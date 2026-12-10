<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\UpdateUserAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListUsersRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Resources\AdminUserResource;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    /**
     * List users.
     *
     * All accounts (active and inactive), 15 per page, by name. `search` matches a fragment of the name
     * or e-mail; `role` keeps one role. Filters combine with AND.
     *
     * @throws AuthorizationException 403 for officers, residents and inactive accounts (`role:admin` middleware)
     */
    public function index(ListUsersRequest $request): AnonymousResourceCollection
    {
        $search = $request->search();
        $role = $request->role();

        $users = User::query()
            ->when($search !== null, function ($query) use ($search): void {
                $pattern = '%'.addcslashes($search, '\\%_').'%';
                $query->where(fn ($query) => $query->where('name', 'like', $pattern)->orWhere('email', 'like', $pattern));
            })
            ->when($role !== null, fn ($query) => $query->where('role', $role))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate((int) config('menel.admin_users_per_page'))
            ->withQueryString();

        return AdminUserResource::collection($users);
    }

    /**
     * Change a user's role or active flag.
     *
     * Send `role`, `is_active` or both. An admin cannot remove their own admin role or deactivate
     * themselves (422). Deactivation signs the user out everywhere and removes them as the assignee of
     * their open reports (the status stays). Every change is written to the audit log.
     *
     * @throws AuthorizationException 403 for officers, residents and inactive accounts (`role:admin` middleware)
     * @throws ValidationException 422 when the admin demotes or deactivates their own account
     */
    public function update(UpdateUserRequest $request, User $user, UpdateUserAccess $updateAccess): AdminUserResource
    {
        /** @var User $admin */
        $admin = $request->user();

        return new AdminUserResource(
            $updateAccess->handle($user, $request->role(), $request->isActive(), $admin),
        );
    }
}
