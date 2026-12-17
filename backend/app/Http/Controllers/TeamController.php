<?php

namespace App\Http\Controllers;

use App\Mail\InvitationMail;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TeamController extends Controller
{
    public function index(Request $request)
    {
        $org = $request->user()->organisation;

        return response()->json([
            'users' => User::where('organisation_id', $org->id)->orderByRaw("role = 'owner' desc")->orderBy('name')->get()->map->toApi(),
            'invitations' => Invitation::whereNull('accepted_at')->where('expires_at', '>', now())->latest()->get()
                ->map(fn ($i) => $this->inviteApi($i)),
            'user_limit' => $org->userLimit(),
            'seats_used' => $org->seatsUsed(),
        ]);
    }

    public function invite(Request $request)
    {
        $org = $request->user()->organisation;
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'name' => ['nullable', 'string', 'max:120'],
            'role' => ['required', Rule::in($this->assignableRoles())],
        ]);
        $email = strtolower($data['email']);

        if (User::where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'This email already has a Mr. Arch account.']);
        }
        Invitation::where('email', $email)->whereNull('accepted_at')->delete();
        if ($org->seatsUsed() >= $org->userLimit()) {
            throw ValidationException::withMessages(['email' => "Your plan allows {$org->userLimit()} users. Disable a user or upgrade your plan to add more."]);
        }

        $invite = Invitation::create([
            'invited_by' => $request->user()->id,
            'email' => $email,
            'name' => $data['name'] ?? null,
            'role' => $data['role'],
            'token' => Str::random(48),
            'expires_at' => now()->addDays(7),
        ]);

        $sent = false;
        try {
            Mail::to($email)->send(new InvitationMail($invite, $org->name, $request->user()->name, $this->link($invite)));
            $sent = true;
        } catch (\Throwable $e) {
            Log::warning('Invitation email failed: '.$e->getMessage());
        }

        return response()->json($this->inviteApi($invite) + ['email_sent' => $sent], 201);
    }

    public function cancelInvite(Invitation $invitation)
    {
        $invitation->delete();

        return response()->json(['ok' => true]);
    }

    public function update(Request $request, User $user)
    {
        $me = $request->user();
        abort_unless($user->organisation_id === $me->organisation_id, 404);
        $data = $request->validate([
            'role' => ['sometimes', Rule::in($this->assignableRoles())],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if ($user->role === 'owner' || $user->id === $me->id) {
            throw ValidationException::withMessages(['role' => 'You cannot change the owner or your own account here.']);
        }
        if (($data['is_active'] ?? false) && ! $user->is_active) {
            $org = $me->organisation;
            if ($org->seatsUsed() >= $org->userLimit()) {
                throw ValidationException::withMessages(['is_active' => 'Your plan has no free user seats.']);
            }
        }
        $user->update($data);
        if (array_key_exists('is_active', $data) && ! $data['is_active']) {
            $user->tokens()->delete();
        }

        return response()->json($user->toApi());
    }

    /** Public: what an invite link is for. */
    public function showInvite(string $token)
    {
        $invite = Invitation::withoutGlobalScopes()->where('token', $token)->first();
        if (! $invite || ! $invite->isUsable()) {
            return response()->json(['message' => 'This invitation link has expired or was already used.'], 404);
        }

        return response()->json([
            'email' => $invite->email,
            'name' => $invite->name,
            'role' => $invite->role,
            'role_name' => config("mrarch.roles.{$invite->role}"),
            'company' => $invite->organisation->name,
        ]);
    }

    /** Public: accept an invite, creating the account. */
    public function acceptInvite(Request $request, string $token)
    {
        $invite = Invitation::withoutGlobalScopes()->where('token', $token)->first();
        if (! $invite || ! $invite->isUsable()) {
            return response()->json(['message' => 'This invitation link has expired or was already used.'], 404);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', \Illuminate\Validation\Rules\Password::min(8)],
        ]);
        if (User::where('email', $invite->email)->exists()) {
            throw ValidationException::withMessages(['name' => 'This email already has an account. Sign in instead.']);
        }
        $user = User::create([
            'organisation_id' => $invite->organisation_id,
            'name' => $data['name'],
            'email' => $invite->email,
            'phone' => $data['phone'] ?? null,
            'role' => $invite->role,
            'password' => $data['password'],
            'last_login_at' => now(),
        ]);
        $invite->update(['accepted_at' => now()]);

        return response()->json(['token' => $user->createToken('app')->plainTextToken] + AuthController::profileFor($user), 201);
    }

    private function assignableRoles(): array
    {
        return array_values(array_diff(array_keys(config('mrarch.roles')), ['owner']));
    }

    private function link(Invitation $invite): string
    {
        return rtrim(config('app.frontend_url'), '/').'/#/invite/'.$invite->token;
    }

    private function inviteApi(Invitation $i): array
    {
        return [
            'id' => $i->id,
            'email' => $i->email,
            'name' => $i->name,
            'role' => $i->role,
            'role_name' => config("mrarch.roles.{$i->role}"),
            'expires_at' => $i->expires_at->toIso8601String(),
            'link' => $this->link($i),
        ];
    }
}
