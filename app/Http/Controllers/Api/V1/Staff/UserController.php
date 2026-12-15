<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\StaffMemberResource;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    /**
     * List active staff members.
     *
     * Active officers and admins, by name, for the assignee select. Not paginated: the city office has
     * a small, bounded number of staff accounts and the select needs all of them.
     *
     * @throws AuthorizationException 403 for residents and inactive accounts (`role:officer,admin` middleware)
     */
    public function index(): AnonymousResourceCollection
    {
        $staff = User::query()
            ->where('is_active', true)
            ->whereIn('role', [UserRole::Officer, UserRole::Admin])
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'role']);

        return StaffMemberResource::collection($staff);
    }
}
