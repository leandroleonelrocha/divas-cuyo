@props(['onHome' => false])

@php
    $homeUrl = route('home');
    $headerIsAdmin = auth()->user()?->isVerifiedAdmin() ?? false;
    $headerAccountUrl = $headerIsAdmin
        ? url('/admin')
        : (auth()->check() ? route('account.dashboard') : route('login.show'));
    $headerAccountLabel = $headerIsAdmin ? 'Administración' : 'Mi cuenta';
    $headerProvinces = \App\Models\Province::query()->active()->orderBy('name')->get(['slug', 'name']);
    $headerProvince = request()->query('provincia', '');
    $telegramUrl = 'https://t.me/+GT3k81Gb4rU1NTgx';
@endphp

<div class="dc-front-header-wrap">
    <div class="dc-front-topbar"></div>
    <header class="dc-front-header">
        <div class="dc-front-header-inner">
            <a href="{{ $homeUrl }}" class="dc-front-brand" aria-label="Divas Cuyo">
                <img src="{{ asset('images/logo-divas-cuyo.webp') }}" alt="Divas Cuyo">
                <span>DIVAS CUYO</span>
            </a>
            <nav class="dc-front-navigation" aria-label="Navegación principal">
                {{-- <label class="dc-front-province-label" for="dc-front-province">Provincia</label>
                <select id="dc-front-province" class="dc-front-province" aria-label="Filtrar por provincia" data-home-url="{{ $homeUrl }}" onchange="var u=this.getAttribute('data-home-url');window.location.href=this.value?u+'?provincia='+encodeURIComponent(this.value):u;">
                    <option value="">Todas las provincias</option>
                    @foreach ($headerProvinces as $headerProvinceItem)
                        <option value="{{ $headerProvinceItem->slug }}" {{ $headerProvince === $headerProvinceItem->slug ? 'selected' : '' }}>{{ $headerProvinceItem->name }}</option>
                    @endforeach
                </select> --}}
                {{-- <a class="dc-front-nav-item" href="{{ $onHome ? '#novedades' : $homeUrl.'#novedades' }}"><span class="dc-front-nav-icon" aria-hidden="true">ϟ</span><span>Novedades</span></a> --}}
                <a class="dc-front-nav-item" href="{{ $onHome ? '#modelos' : $homeUrl.'#modelos' }}"><span class="dc-front-nav-icon" aria-hidden="true">◇</span><span>Modelos</span></a>
                <a class="dc-front-nav-item" href="{{ $onHome ? '#destacadas' : $homeUrl.'#destacadas' }}"><span class="dc-front-nav-icon" aria-hidden="true">☆</span><span>Destacadas</span></a>
                <a class="dc-front-nav-item dc-front-telegram" href="{{ $telegramUrl }}" target="_blank" rel="noopener noreferrer"><span class="dc-front-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="25" height="25" fill="currentColor" focusable="false"><path d="M23.91 3.79L20.3 20.84c-.25 1.21-.98 1.5-2 .94l-5.5-4.07-2.66 2.57c-.3.3-.55.56-1.1.56-.72 0-.6-.27-.84-.95L6.3 13.7l-5.45-1.7c-1.18-.35-1.19-1.16.26-1.75l21.26-8.2c.97-.43 1.87.2 1.54 1.73z"/></svg></span><span>Telegram</span></a>
                @if (auth()->guest())
                    <a class="dc-front-create" href="{{ route('register.show') }}">Crear perfil</a>
                @else
                    @php
                        $frontUser = auth()->user();
                        $frontProfile = $frontUser->modelProfile;
                        $frontAvatar = $frontProfile?->currentApprovedPhotos()->first();
                    @endphp
                    <details class="dc-front-user-menu">
                        <summary aria-label="Abrir menú de usuario">
                            <span class="dc-front-user-avatar">
                                @if ($frontAvatar)
                                    <img src="{{ route('account.photos.file', [$frontAvatar, 'thumbnail']) }}" alt="">
                                @else
                                    {{ strtoupper(substr($frontUser->name, 0, 1)) }}
                                @endif
                            </span>
                            <span>{{ mb_convert_case($frontUser->name, MB_CASE_TITLE, 'UTF-8') }}</span>
                        </summary>
                        <div class="dc-front-user-menu-panel">
                            <a href="{{ $headerAccountUrl }}">{{ $headerAccountLabel }}</a>
                            <a href="{{ route('account.password.edit') }}">Cambiar contraseña</a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit">Cerrar sesión</button>
                            </form>
                        </div>
                    </details>
                @endif
                {{-- <a class="dc-front-star" href="{{ $onHome ? '#favoritos' : $homeUrl.'#favoritos' }}" aria-label="Favoritos">★</a> --}}
                <details class="dc-front-user-menu">
                    <summary class="dc-front-menu" aria-label="Abrir menú">☰</summary>
                    <div class="dc-front-user-menu-panel">
                        <a href="{{ $homeUrl }}#modelos">Explorar modelos</a>
                        <a href="{{ $telegramUrl }}" target="_blank" rel="noopener noreferrer">Canal de Telegram ↗</a>
                        <a href="{{ $headerAccountUrl }}">{{ $headerAccountLabel }}</a>
                            <a href="{{ route('account.password.edit') }}">Cambiar contraseña</a>
                        <a href="{{ route('terms.show') }}">Términos y condiciones</a>
                    </div>
                </details>
            </nav>
        </div>
    </header>
</div>