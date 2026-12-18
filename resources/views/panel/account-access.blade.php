<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Usuarios</title>
    @include('panel.partials.dashboard-modern-styles')
    @include('panel.partials.usuarios-saas-overrides')
    <style>
        body.dashboard-modern .account-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }
        body.dashboard-modern .account-grid .field { display: flex; flex-direction: column; gap: 6px; margin: 0; min-width: 0; }
        body.dashboard-modern .account-grid .field label { margin: 0; }
        body.dashboard-modern .account-help { margin: 0; line-height: 1.4; }
        body.dashboard-modern .account-grid .field input,
        body.dashboard-modern .account-grid .field select { width: 100%; min-height: 44px; }
        body.dashboard-modern .account-status { margin-bottom: 16px; }
        body.dashboard-modern .account-page .panel-card-header { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 16px; }
        body.dashboard-modern .account-page .panel-card-header .actions { display: flex; align-items: center; gap: 12px; margin: 0; flex-wrap: wrap; }
        body.dashboard-modern .account-page .panel-section-title { margin: 0; }
        body.dashboard-modern .account-modal .user-modal-panel { width: min(680px, 100%); padding: 24px; border: 1px solid #dbe4f0; outline: none; }
        body.dashboard-modern .account-modal .user-modal-header { align-items: center; gap: 16px; margin-bottom: 20px; }
        body.dashboard-modern .account-modal .user-modal-header h2 { margin: 0; }
        body.dashboard-modern .account-modal .account-role { grid-column: 1 / -1; }
        body.dashboard-modern .account-modal .field-actions { display: flex; justify-content: flex-end; margin: 20px 0 0; }
        body.dashboard-modern .account-modal form > .field { display: flex; flex-direction: column; gap: 6px; margin: 16px 0 0; }
        body.dashboard-modern .account-modal .user-modal-panel:focus-visible { outline: 2px solid #2563eb; outline-offset: 3px; }
        @media (max-width: 640px) {
            body.dashboard-modern .account-grid { grid-template-columns: 1fr; }
            body.dashboard-modern .account-modal .user-modal-panel { padding: 20px; }
        }
    </style>
</head>
<body class="dashboard-modern">
@include('panel.partials.topbar-saas', [
    'activeRoute' => 'panel.configuracion.cuentas',
    'module' => 'config',
    'pageTitle' => 'Usuarios',
    'showModuleContext' => false,
])

<main class="wrap account-page">
    <section class="module-header">
        <div class="module-header-copy">
            <h1 class="module-header-title">Usuarios</h1>
        </div>
    </section>

    @if (session('panel_message'))
        <div class="notice account-status" role="status">{{ session('panel_message') }}</div>
    @endif


    <section class="card panel-card">
        <div class="panel-card-header">
            <h2 class="panel-section-title">Usuarios registrados</h2>
            <div class="actions"><span class="chip chip--neutral">{{ $accounts->count() }} {{ $accounts->count() === 1 ? 'usuario' : 'usuarios' }}</span>@if($editAccount)<a class="btn btn-primary" href="{{ route('panel.configuracion.cuentas') }}">+ Crear usuario</a>@else<button type="button" class="btn btn-primary" data-user-create-open>+ Crear usuario</button>@endif</div>
        </div>
        <div class="panel-table-shell">
            <table class="panel-table">
                <thead><tr><th>Nombre</th><th>Correo electrónico</th><th>Rol</th><th>Estado</th><th>Último ingreso</th><th>Acciones</th></tr></thead>
                <tbody>
                @forelse ($accounts as $account)
                    <tr>
                        <td>{{ $account->nombre }}</td>
                        <td>{{ $account->correo }}</td>
                        <td>{{ $account->role_label }}</td>
                        <td>{{ (int) $account->estado === 1 ? 'Activo' : 'Inactivo' }}</td>
                        <td>{{ $account->last_login_label }}</td><td>@if($account->can_edit)<a class="btn btn-ghost" href="{{ route('panel.configuracion.cuentas',['edit'=>$account->id]) }}">Editar</a>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6">No hay usuarios registrados.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <div class="user-modal-shell account-modal" data-user-create-modal @if($errors->any() || $editAccount) aria-hidden="false" @else hidden aria-hidden="true" @endif><div class="user-modal-backdrop" data-user-create-close></div><div class="user-modal-panel" role="dialog" aria-modal="true" aria-labelledby="account-create-title" tabindex="-1">
        <div class="user-modal-header"><h2 id="account-create-title" class="panel-section-title-lg">{{ $editAccount ? 'Editar usuario' : 'Crear usuario' }}</h2><button type="button" class="btn btn-ghost" data-user-create-close>Cerrar</button></div>@if($errors->any())<div class="notice error" role="alert">{{ implode(' ', $errors->all()) }}</div>@endif

        <form method="post" action="{{ $editAccount ? route('panel.configuracion.cuentas.update',$editAccount->id) : route('panel.configuracion.cuentas.store') }}">
            @csrf
            <div class="account-grid">
                <div class="field">
                    <label for="account-name">Nombre completo</label>
                    <input id="account-name" name="nombre" maxlength="120" autocomplete="name" required value="{{ old('nombre',$editAccount?->nombre) }}">
                </div>
                <div class="field">
                    <label for="account-email">Correo electrónico</label>
                    <input id="account-email" type="email" name="correo" maxlength="120" autocomplete="email" required value="{{ old('correo',$editAccount?->correo) }}">
                </div>
                <div class="field">
                    <label for="account-password">{{ $editAccount ? 'Nueva contraseña (opcional)' : 'Contraseña' }}</label>
                    <input id="account-password" type="password" name="password" maxlength="128" autocomplete="new-password" @required(!$editAccount)>
                </div>
                <div class="field">
                    <label for="account-password-confirmation">{{ $editAccount ? 'Confirmar nueva contraseña' : 'Confirmar contraseña' }}</label>
                    <input id="account-password-confirmation" type="password" name="password_confirmation" maxlength="128" autocomplete="new-password" @required(!$editAccount)>
                </div>
                <div class="field account-role">
                    <label for="account-role">Rol</label>
                    <select id="account-role" name="functional_role" required>
                        @if($editAccount)<option value="preserve" @selected(old('functional_role','preserve') === 'preserve')>{{ $editAccount->role_label }}</option>@else<option value="">Selecciona un rol</option>@endif
                        @if ($isSuperadmin)<option value="superadmin" @selected(old('functional_role') === 'superadmin')>Superadministrador</option>@endif
                        @if ($canCreateTi)<option value="admin_ti" @selected(old('functional_role') === 'admin_ti')>Administrador TI</option>@endif
                        @if ($canGrantSgiAdministrator)<option value="admin_sgi" @selected(old('functional_role') === 'admin_sgi')>Administrador SGI</option>@endif
                    </select>
                </div>
            </div>
            @if($editAccount)<div class="field"><label for="account-state">Estado</label><select id="account-state" name="estado" required><option value="1" @selected((string)old('estado',$editAccount->estado)==='1')>Activo</option><option value="0" @selected((string)old('estado',$editAccount->estado)==='0')>Inactivo</option></select></div>@endif<div class="field-actions"><button class="btn btn-primary" type="submit">{{ $editAccount ? 'Guardar cambios' : 'Crear usuario' }}</button></div>
        </form>
    </div></div>
</main>

</body>
</html>
