@include('auth.partials.header', ['title' => 'Activar mi cuenta', 'active' => 'login'])
<section class="auth-layout auth-layout--single">
    @if ($valid)
        <form class="contact-form auth-card" method="POST" action="{{ route('account.invitation.accept', $token) }}">
            @csrf
            <h1>Activá tu cuenta</h1>
            <p>Elegí tu contraseña. Al guardar, se verificará tu correo y podrás ingresar a tu perfil existente.</p>
            @error('invitation')<p role="alert">{{ $message }}</p>@enderror
            <label>Nueva contraseña <input type="password" name="password" autocomplete="new-password" minlength="8" required></label>
            @error('password')<p role="alert">{{ $message }}</p>@enderror
            <label>Repetir contraseña <input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required></label>
            <button type="submit">Guardar contraseña y activar cuenta</button>
        </form>
    @else
        <div class="auth-card">
            <h1>Invitación no disponible</h1>
            <p>El enlace venció, ya fue utilizado o cambió el correo de la cuenta. Solicitá una nueva invitación a la administración.</p>
            <a href="{{ route('login.show') }}">Ir a iniciar sesión</a>
        </div>
    @endif
</section>
@include('auth.partials.footer')
