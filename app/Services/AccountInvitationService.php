<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\AccountInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountInvitationService
{
    public function send(User $user, bool $resend = false): bool
    {
        return DB::transaction(function () use ($user, $resend): bool {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($owner->isAdmin() || $owner->hasVerifiedEmail() || ! $owner->modelProfile()->exists()
                || str_ends_with(strtolower($owner->email), '.test')) {
                return false;
            }
            $existing = DB::table('account_invitations')->where('user_id', $owner->id)->first();
            if (! $resend && $existing && $existing->email === $owner->email && now()->lt($existing->expires_at)) {
                return false;
            }
            $token = Str::random(64);
            DB::table('account_invitations')->updateOrInsert(['user_id' => $owner->id], [
                'email' => $owner->email, 'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(48), 'created_at' => now(), 'updated_at' => now(),
            ]);
            // Bind delivery to the address being invited, even if the account changes before queue processing.
            Notification::route('mail', $owner->email)->notify(new AccountInvitation($token, $owner->name));

            return true;
        });
    }

    public function valid(string $token): bool
    {
        return DB::table('account_invitations as invitations')->join('users', 'users.id', '=', 'invitations.user_id')
            ->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())
            ->whereColumn('invitations.email', 'users.email')->whereNull('users.email_verified_at')
            ->where('users.is_admin', false)->exists();
    }

    public function accept(string $token, string $password): void
    {
        DB::transaction(function () use ($token, $password): void {
            $invitation = DB::table('account_invitations')->where('token_hash', hash('sha256', $token))->first();
            $owner = $invitation ? User::query()->lockForUpdate()->find($invitation->user_id) : null;
            // Lock owner first, matching send(), then re-read the invitation to prevent token reuse/resend races.
            $current = $owner ? DB::table('account_invitations')->where('user_id', $owner->id)->lockForUpdate()->first() : null;
            if (! $current || ! hash_equals($current->token_hash, hash('sha256', $token))
                || now()->gte($current->expires_at) || $current->email !== $owner->email
                || $owner->isAdmin() || $owner->hasVerifiedEmail() || ! $owner->modelProfile()->exists()) {
                throw ValidationException::withMessages(['invitation' => 'La invitación no es válida o venció. Solicitá una nueva a la administración.']);
            }
            $owner->forceFill([
                'password' => $password, 'email_verified_at' => now(), 'remember_token' => Str::random(60),
            ])->save();
            DB::table('account_invitations')->where('user_id', $owner->id)->delete();
            $owner->emailVerificationToken()->delete();
            Password::deleteToken($owner);
            DB::table('sessions')->where('user_id', $owner->id)->delete();
        });
    }
}
