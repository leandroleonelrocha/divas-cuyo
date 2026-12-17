<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cambiar contraseña · Divas Cuyo</title>
    @vite('resources/css/styles.css')
    <script src="{{ asset('js/notifications.js') }}" defer></script>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ asset('favicon-192.png') }}" type="image/png" sizes="192x192">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
</head>
<body class="account-mobile-navigation account-page account-dashboard-page profile-page">
<div class="account-app-shell">
    @include('account.partials.sidebar')
    <main class="account-main" id="contenido-principal">
        @include('account.partials.topbar', ['label' => auth()->user()->name])
        <section class="account-card" aria-labelledby="password-title">
            <div class="account-section-heading">
                <div>
                    <p class="account-kicker">Seguridad de tu cuenta</p>
                    <h1 id="password-title">Cambiar contraseña</h1>
                </div>
            </div>
            @if (session('success'))
                <x-notify type="success" :message="session('success')" />
            @endif
            <p class="profile-help">Ingresá tu contraseña actual y elegí una nueva de al menos 8 caracteres.</p>
            <form method="POST" action="{{ route('account.password.update') }}" class="profile-fields">
                @csrf
                @method('PUT')
                <label class="profile-form-actions-full">Contraseña actual
                    <input type="password" name="current_password" autocomplete="current-password" required @error('current_password') aria-invalid="true" aria-describedby="current-password-error" @enderror>
                    @error('current_password')<span id="current-password-error" role="alert">{{ $message }}</span>@enderror
                </label>
                <label>Nueva contraseña
                    <input type="password" name="password" autocomplete="new-password" minlength="8" required @error('password') aria-invalid="true" aria-describedby="new-password-error" @enderror>
                    @error('password')<span id="new-password-error" role="alert">{{ $message }}</span>@enderror
                </label>
                <label>Confirmar nueva contraseña
                    <input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required>
                </label>
                <div class="profile-form-actions profile-form-actions-full">
                    <button type="submit" class="account-primary-action">Guardar contraseña</button>
                </div>
            </form>
        </section>
    </main>
</div>
</body>
</html>
