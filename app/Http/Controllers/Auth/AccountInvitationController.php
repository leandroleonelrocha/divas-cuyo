<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AccountInvitationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class AccountInvitationController extends Controller
{
    public function show(string $token, AccountInvitationService $invitations)
    {
        $valid = $invitations->valid($token);

        return response()->view('auth.account-invitation', compact('token', 'valid'), $valid ? 200 : 410)
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function accept(Request $request, string $token, AccountInvitationService $invitations)
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ], [
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);
        $invitations->accept($token, $data['password']);

        return to_route('login.show')->with('status', 'Tu cuenta está activada y tu correo fue verificado. Ingresá con la contraseña que elegiste.');
    }
}
