<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListUsersRequest;
use App\Http\Requests\UpdateUserRoleRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * User Management — Super Admin only (UserPolicy). Distinct from
 * PlayerController::updateAccount / ClubController's own flows, which edit
 * a Club/Player's own profile; this screen manages the login account
 * itself (role, status, forced password reset) for any user in the system.
 */
class UserController extends Controller
{
    public function __construct(private readonly UserService $userService) {}

    /** GET /users */
    public function index(ListUsersRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $users = $this->userService->list($request->validated());

        return $this->paginated($users, UserResource::collection($users->items()));
    }

    /** PATCH /users/{user}/role */
    public function updateRole(UpdateUserRoleRequest $request, User $user): JsonResponse
    {
        Gate::authorize('updateRole', $user);

        $role = Role::from($request->validated('role'));

        return $this->ok(new UserResource($this->userService->updateRole($user, $role)), 'Role updated.');
    }

    /** POST /users/{user}/suspend */
    public function suspend(User $user): JsonResponse
    {
        Gate::authorize('changeStatus', $user);

        return $this->ok(new UserResource($this->userService->suspend($user)), 'User suspended.');
    }

    /** POST /users/{user}/reactivate */
    public function reactivate(User $user): JsonResponse
    {
        Gate::authorize('changeStatus', $user);

        return $this->ok(new UserResource($this->userService->reactivate($user)), 'User reactivated.');
    }

    /** POST /users/{user}/force-password-reset */
    public function forcePasswordReset(User $user): JsonResponse
    {
        Gate::authorize('forcePasswordReset', $user);

        return $this->ok(new UserResource($this->userService->forcePasswordReset($user)), 'Password reset will be required on next login.');
    }
}
