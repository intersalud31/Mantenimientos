<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión | Gestión Interna</title>
    @include('shared.typography')
    <style>
        :root { --auth-bg:#eef3f8; --auth-panel:#fff; --auth-ink:#0f172a; --auth-muted:#64748b; --auth-line:#dbe5f2; --auth-blue:#2563eb; }
        * { box-sizing:border-box; }
        body { margin:0; color:var(--auth-ink); background:var(--auth-bg); }
        button,input { font:inherit; }
        .auth-shell { min-height:100vh; min-height:100dvh; display:grid; place-items:center; padding:24px 16px; }
        .auth-form-pane { width:100%; max-width:430px; }
        .auth-card { padding:32px; background:var(--auth-panel); border-radius:20px; box-shadow:0 8px 30px rgba(15,23,42,.07); }
        .auth-card-brand { display:flex; align-items:center; gap:12px; margin-bottom:28px; }
        .auth-brand-mark { display:grid; place-items:center; width:42px; height:42px; border-radius:12px; background:var(--auth-blue); color:#fff; flex:none; font-weight:700; font-size:14px; }
        .auth-brand-copy strong,.auth-brand-copy span { display:block; }
        .auth-brand-copy strong { font-size:16px; line-height:1.4; }
        .auth-brand-copy span { margin-top:2px; font-size:12px; color:var(--auth-muted); }
        h1 { margin:0 0 24px; font-size:25px; line-height:1.25; }
        .auth-field { margin-bottom:18px; }
        .auth-field > label { display:block; margin-bottom:7px; font-size:14px; font-weight:600; }
        .auth-input-wrap { position:relative; }
        .auth-input { width:100%; min-height:46px; padding:11px 13px; border:1px solid var(--auth-line); border-radius:10px; color:var(--auth-ink); background:#fff; }
        .auth-input::placeholder { color:#8492a6; }
        .auth-password-input { padding-right:48px; }
        .auth-input:focus-visible,button:focus-visible,a:focus-visible { outline:2px solid var(--auth-blue); outline-offset:3px; }
        .auth-password-toggle { position:absolute; right:3px; top:50%; transform:translateY(-50%); display:grid; place-items:center; width:40px; height:40px; border:0; border-radius:8px; background:transparent; color:var(--auth-muted); cursor:pointer; }
        .auth-password-toggle svg { width:21px; height:21px; }
        .auth-password-toggle:hover { background:#f1f5f9; }
        .auth-options { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin:4px 0 24px; font-size:13px; }
        .auth-remember { display:flex; align-items:center; gap:8px; cursor:pointer; min-height:32px; }
        .auth-remember input { width:16px; height:16px; margin:0; accent-color:var(--auth-blue); }
        .auth-link { color:var(--auth-blue); text-decoration:none; }
        .auth-link:hover { text-decoration:underline; }
        .auth-submit { width:100%; min-height:46px; border:0; border-radius:10px; background:var(--auth-blue); color:#fff; font-weight:600; cursor:pointer; }
        .auth-submit:hover { background:#1d4ed8; }
        .auth-error { margin:0 0 18px; padding:12px; color:#991b1b; background:#fef2f2; border-radius:10px; font-size:14px; line-height:1.5; }
        @media(max-width:480px) { .auth-card { padding:26px 22px; } .auth-card-brand { margin-bottom:24px; } }
    </style>
</head>
<body>
    <main class="auth-shell">
        <section class="auth-form-pane" aria-label="Formulario de inicio de sesión">
            <div class="auth-card">
                <div class="auth-card-brand">
                    <span class="auth-brand-mark" aria-hidden="true">GI</span>
                    <span class="auth-brand-copy">
                        <strong>Gestión Interna</strong>
                        <span>Intersalud Ocupacional</span>
                    </span>
                </div>

                <h1>Iniciar sesión</h1>

                @if (session('error_login'))
                    <div class="auth-error">{{ session('error_login') }}</div>
                @endif

                <form method="POST" action="{{ route('login.store') }}">
                    @csrf

                    <div class="auth-field">
                        <label for="correo">Usuario o correo electrónico</label>
                        <div class="auth-input-wrap">
                            <input
                                id="correo"
                                class="auth-input"
                                type="email"
                                name="correo"
                                value="{{ old('correo') }}"
                                placeholder="nombre@empresa.com"
                                required
                                autofocus
                                autocomplete="email"
                            >
                        </div>
                    </div>

                    <div class="auth-field">
                        <label for="password">Contraseña</label>
                        <div class="auth-input-wrap">
                            <input
                                id="password"
                                class="auth-input auth-password-input"
                                type="password"
                                name="password"
                                placeholder="Ingresa tu contraseña"
                                required
                                autocomplete="current-password"
                            >
                            <button
                                type="button"
                                class="auth-password-toggle"
                                aria-label="Mostrar contraseña"
                                aria-pressed="false"
                                data-password-toggle
                            >
                                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">
                                    <path d="M2.8 12s3.2-5.5 9.2-5.5 9.2 5.5 9.2 5.5-3.2 5.5-9.2 5.5S2.8 12 2.8 12Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M12 14.4a2.4 2.4 0 1 0 0-4.8 2.4 2.4 0 0 0 0 4.8Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    @if (\Illuminate\Support\Facades\Route::has('password.request'))
                    <div class="auth-options">
                        @if (\Illuminate\Support\Facades\Route::has('password.request'))<a class="auth-link" href="{{ route('password.request') }}">¿Olvidaste tu contraseña?</a>@endif
                    </div>
                    @endif

                    <button class="auth-submit" type="submit">Iniciar sesión</button>
                </form>

            </div>
        </section>
    </main>

    <script>
        document.querySelectorAll('[data-password-toggle]').forEach((button) => {
            button.addEventListener('click', () => {
                const input = document.getElementById('password');
                if (!input) {
                    return;
                }

                const isHidden = input.type === 'password';
                input.type = isHidden ? 'text' : 'password';
                button.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
                button.setAttribute('aria-label', isHidden ? 'Ocultar contraseña' : 'Mostrar contraseña');
            });
        });
    </script>
</body>
</html>
