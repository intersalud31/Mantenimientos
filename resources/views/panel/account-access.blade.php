<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cuentas de acceso</title>
    @include('panel.partials.dashboard-modern-styles')
    @include('panel.partials.usuarios-saas-overrides')
    <style>
        body.dashboard-modern .account-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }
        body.dashboard-modern .account-grid .field { display: grid; gap: 6px; }
        body.dashboard-modern .account-help { margin: 4px 0 0; }
        body.dashboard-modern .account-grid .field input,
        body.dashboard-modern .account-grid .field select { width: 100%; min-height: 44px; }
        body.dashboard-modern .account-status { margin-bottom: 16px; }
        @media (max-width: 640px) {
            body.dashboard-modern .account-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body class="dashboard-modern">
@include('panel.partials.topbar-saas', [
    'activeRoute' => 'panel.configuracion.cuentas',
    'module' => 'config',
    'pageTitle' => 'Cuentas de acceso',
    'showModuleContext' => false,
])

<main class="wrap">
    <section class="module-header">
        <div class="module-header-copy">
            <h1 class="module-header-title">Cuentas de acceso</h1>
        </div>
    </section>

    @if (session('panel_message'))
        <div class="notice account-status" role="status">{{ session('panel_message') }}</div>
    @endif
    @if ($errors->any())
        <section class="card panel-card"><div class="notice error" role="alert">{{ implode(' ', $errors->all()) }}</div></section>
    @endif

    <section class="card panel-card">
        <div class="panel-card-header"><h2 class="panel-section-title">Crear cuenta</h2></div>

        <form method="post" action="{{ route('panel.configuracion.cuentas.store') }}">
            @csrf
            <div class="account-grid">
                <div class="field">
                    <label for="account-name">Nombre completo</label>
                    <input id="account-name" name="nombre" maxlength="120" autocomplete="name" required value="{{ old('nombre') }}">
                </div>
                <div class="field">
                    <label for="account-email">Correo electrónico</label>
                    <input id="account-email" type="email" name="correo" maxlength="120" autocomplete="email" required value="{{ old('correo') }}">
                </div>
                <div class="field">
                    <label for="account-password">Contraseña</label>
                    <input id="account-password" type="password" name="password" minlength="12" maxlength="128" autocomplete="new-password" required aria-describedby="account-password-help">
                    <small id="account-password-help" class="muted account-help">Mínimo 12 caracteres</small>
                </div>
                <div class="field">
                    <label for="account-password-confirmation">Confirmar contraseña</label>
                    <input id="account-password-confirmation" type="password" name="password_confirmation" minlength="12" maxlength="128" autocomplete="new-password" required>
                    <small class="muted account-help">Usa una contraseña única y entrégala por un canal seguro.</small>
                </div>
                <div class="field">
                    <label for="account-role">Rol</label>
                    <select id="account-role" name="functional_role" required>
                        <option value="">Selecciona un rol</option>
                        @if ($isSuperadmin)<option value="superadmin" @selected(old('functional_role') === 'superadmin')>Superadministrador</option>@endif
                        @if ($canCreateTi)<option value="admin_ti" @selected(old('functional_role') === 'admin_ti')>Administrador TI</option>@endif
                        @if ($canGrantSgiAdministrator)<option value="admin_sgi" @selected(old('functional_role') === 'admin_sgi')>Administrador SGI</option>@endif
                    </select>
                </div>
            </div>
            <div class="field-actions"><button class="btn btn-primary" type="submit">Crear cuenta</button></div>
        </form>
    </section>

    <section class="card panel-card">
        <div class="panel-card-header">
            <h2 class="panel-section-title">Cuentas registradas</h2>
            <span class="chip chip--neutral">{{ $accounts->count() }} {{ $accounts->count() === 1 ? 'cuenta' : 'cuentas' }}</span>
        </div>
        <div class="panel-table-shell">
            <table class="panel-table">
                <thead><tr><th>Nombre</th><th>Correo electrónico</th><th>Rol</th><th>Estado</th><th>Último ingreso</th></tr></thead>
                <tbody>
                @forelse ($accounts as $account)
                    <tr>
                        <td>{{ $account->nombre }}</td>
                        <td>{{ $account->correo }}</td>
                        <td>{{ $account->role_label }}</td>
                        <td>{{ (int) $account->estado === 1 ? 'Activa' : 'Inactiva' }}</td>
                        <td>{{ $account->last_login_label }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">No hay cuentas registradas.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</main>

</body>
</html>
