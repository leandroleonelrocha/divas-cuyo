<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    public function requestForm()
    {
        return view('auth.forgot-password');
    }

    public function sendLink(ForgotPasswordRequest $request)
    {
        Password::sendResetLink(['email' => $request->string('email')->toString()]);

        return redirect()->route('password.request')->with('status', 'Si el correo está registrado, recibirás instrucciones para recuperar tu contraseña.');
    }

    public function resetForm(Request $request, string $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    public function reset(ResetPasswordRequest $request)
    {
        $verified = false;
        $activated = false;
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, string $password) use (&$verified, &$activated): void {
                DB::transaction(function () use ($user, $password, &$verified, &$activated): void {
                    $owner = User::query()->lockForUpdate()->findOrFail($user->id);
                    if ($owner->email !== $user->email) {
                        throw ValidationException::withMessages(['email' => 'El correo de la cuenta cambió. Solicitá un nuevo enlace.']);
                    }
                    // The password broker has already validated the emailed recovery token.
                    // It can also activate an invitation bound to this same address.
                    $invited = DB::table('account_invitations')->where('user_id', $owner->id)
                        ->where('email', $owner->email)->exists();
                    $activated = $invited && ! $owner->hasVerifiedEmail() && ! $owner->isAdmin()
                        && $owner->modelProfile()->exists();
                    $owner->forceFill([
                        'password' => $password,
                        'remember_token' => Str::random(60),
                        'email_verified_at' => $activated ? now() : $owner->email_verified_at,
                    ])->save();
                    if ($activated) {
                        DB::table('account_invitations')->where('user_id', $owner->id)->delete();
                        $owner->emailVerificationToken()->delete();
                    }
                    DB::table('sessions')->where('user_id', $owner->id)->delete();
                    $verified = $owner->hasVerifiedEmail();
                });
            },
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login.show')->with('status', $activated
                ? 'Tu contraseña fue actualizada y tu correo fue verificado. Ya podés iniciar sesión.'
                : ($verified ? 'Tu contraseña fue actualizada. Ya podés iniciar sesión.'
                    : 'Tu contraseña fue actualizada. Todavía necesitás verificar tu correo antes de ingresar.'));
        }

        return redirect()->route('password.reset', [
            'token' => $request->string('token')->toString(),
            'email' => $request->string('email')->toString(),
        ])->withErrors([
            'email' => 'El enlace de recuperación no es válido o venció. Solicitá uno nuevo.',
        ]);
    }
}
