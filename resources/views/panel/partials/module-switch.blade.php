<style>
    .app-module-switch {display:grid;gap:8px;padding:16px 0;border-top:1px solid #ffffff18;border-bottom:1px solid #ffffff18}
    .app-module-switch-title {padding:0 10px;color:#9ca3af;font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.14em}
    .app-module-switch .app-module-link {display:flex;align-items:center;gap:10px;padding:10px;border:1px solid #ffffff18;border-radius:10px;text-decoration:none;color:#d1d5db;background:#ffffff05}
    .app-module-switch .app-module-link:hover {background:#ffffff10;color:#fff}
    .app-module-switch .app-module-link--active {background:#2563eb24;border-color:#3b82f6;color:#fff}
    .app-module-switch .app-module-copy {display:grid;gap:2px;min-width:0}
    .app-module-switch .app-module-copy strong {font-size:.85rem}
    .app-module-switch .app-module-copy small {font-size:.7rem;color:#9ca3af}
    body.app-sidebar-collapsed .app-module-switch-title,body.app-sidebar-collapsed .app-module-copy {display:none}
    body.app-sidebar-collapsed .app-module-link {justify-content:center;padding:8px}
</style>
<nav class="app-module-switch" aria-label="Cambiar de módulo">
    <span class="app-module-switch-title">Módulos</span>
    @can('access-panel')
    <a class="app-module-link {{ $activeModule === 'ti' ? 'app-module-link--active' : '' }}" href="{{ route('panel') }}" title="Módulo TI · Mantenimientos de computadores" data-app-sidebar-link @if($activeModule === 'ti') aria-current="true" @endif>
        <span class="app-nav-icon" aria-hidden="true">TI</span>
        <span class="app-module-copy"><strong>Módulo TI</strong><small>Equipos y mantenimientos</small></span>
    </a>
    @endcan
    @can('sgi.read')
    <a class="app-module-link {{ $activeModule === 'sgi' ? 'app-module-link--active' : '' }}" href="{{ route('sgi.index') }}" title="Módulo SGI · Mantenimiento e inspección" data-app-sidebar-link @if($activeModule === 'sgi') aria-current="true" @endif>
        <span class="app-nav-icon" aria-hidden="true">SGI</span>
        <span class="app-module-copy"><strong>Módulo SGI</strong><small>Mantenimiento e inspección</small></span>
    </a>
    @endcan
</nav>
