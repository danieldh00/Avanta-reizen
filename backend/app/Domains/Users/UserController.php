<?php

namespace App\Domains\Users;

use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Support\Http\LimitKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * /api/gebruikers: list, invite, change name and role, block and unblock (right `gebruikers`, see users-routes.php).
 * The answer never holds a password, token or 2FA data.
 */
class UserController
{
    public function __construct(private readonly UserManager $users) {}

    public function index(): JsonResponse
    {
        $users = User::query()
            ->select(['id', 'name', 'email', 'role', 'email_verified_at', 'blocked_at', 'last_login_at', 'created_at', 'two_factor_secret', 'two_factor_confirmed_at', 'guide_id'])
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $users->map(fn (User $user): array => $this->present($user))->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        // Addresses are stored in lower case (CHECK users_email_lower); compare them that way as well.
        $request->merge(['email' => LimitKey::email($request)]);
        $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'email' => UserEmailRules::for(),
            'role' => ['nullable', Rule::enum(Role::class)],
        ]);

        $user = $this->users->invite(
            $this->actor($request),
            $request->string('name')->trim()->value(),
            $request->string('email')->value(),
            $this->role($request->input('role')),
        );

        return response()->json(['data' => $this->present($user) + ['mail_sent' => $this->users->canMail()]], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'role' => ['present', 'nullable', Rule::enum(Role::class)],
            // The guide profile of a trip leader: they see the bookings of its departures. Only kept with that role.
            'guide_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('guides', 'id')],
        ]);
        $role = $this->role($request->input('role'));
        $guideId = $request->exists('guide_id') ? $request->input('guide_id') : $user->guide_id;
        $user = $this->users->update(
            $this->actor($request),
            $user,
            $request->string('name')->trim()->value(),
            $role,
            $role === Role::TripLeader && is_string($guideId) ? $guideId : null,
        );

        return response()->json(['data' => $this->present($user)]);
    }

    public function block(Request $request, User $user): JsonResponse
    {
        return response()->json(['data' => $this->present($this->users->block($this->actor($request), $user))]);
    }

    public function unblock(Request $request, User $user): JsonResponse
    {
        return response()->json(['data' => $this->present($this->users->unblock($this->actor($request), $user))]);
    }

    public function resendInvite(Request $request, User $user): JsonResponse
    {
        $this->users->resendInvite($this->actor($request), $user);

        return response()->json(['data' => $this->present($user) + ['mail_sent' => $this->users->canMail()]]);
    }

    public function resetTwoFactor(Request $request, User $user): JsonResponse
    {
        return response()->json(['data' => $this->present($this->users->resetTwoFactor($this->actor($request), $user))]);
    }

    /** @return array<string, string|bool|null> */
    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role?->value,
            'role_label' => $user->role?->label(),
            'guide_id' => $user->guide_id,
            'blocked' => $user->isBlocked(),
            'invite_pending' => $user->hasPendingInvite(),
            'two_factor_enabled' => $user->hasTwoFactor(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'created_at' => $user->created_at->toIso8601String(),
        ];
    }

    private function role(mixed $value): ?Role
    {
        return is_string($value) && $value !== '' ? Role::from($value) : null;
    }

    private function actor(Request $request): User
    {
        /** @var User $actor */
        $actor = $request->user();

        return $actor;
    }
}
