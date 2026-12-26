@php
    $currentRoute = $activeRoute ?? optional(request()->route())->getName();
    if (str_starts_with((string) $currentRoute, 'sgi.spaces.')) {
        $currentRoute = 'sgi.spaces.index';
    }
    $module = str_starts_with((string) $currentRoute, 'panel.configuracion.') ? 'config' : ($module ?? 'ti');
    $homeRoute = $module === 'sgi' ? 'sgi.dashboard' : ($module === 'config' ? 'panel.configuracion.cuentas' : 'panel.reportes');
    $periodoConsulta = $periodoConsulta ?? null;
    $periodoQuery = [];

    if (is_array($periodoConsulta)) {
        $periodoQuery = array_filter([
            'anio' => $periodoConsulta['anio'] ?? null,
            'semestre' => $periodoConsulta['semestre'] ?? null,
        ], static fn ($valor) => $valor !== null && $valor !== '');
    }

    $brand = $brand ?? 'Mantenimientos TI';
    $subbrand = $subbrand ?? 'Dashboard administrativo';
    $pageTitle = $pageTitle ?? '';
    $pageSubtitle = $pageSubtitle ?? '';
    $showModuleContext = (bool) ($showModuleContext ?? true);
    $showSearch = (bool) ($showSearch ?? false);
    $searchAction = $searchAction ?? '';
    $searchName = $searchName ?? 'q';
    $searchValue = $searchValue ?? '';
    $searchPlaceholder = $searchPlaceholder ?? 'Buscar';
    $searchLabel = $searchLabel ?? 'Buscar';
    $authUser = auth()->user() ?? (session()->has('usuario_autenticado') ? (object) session('usuario_autenticado') : null);
    $authName = trim((string) ($authUser->name ?? $authUser->nombre ?? $authUser->correo ?? 'Administrador'));
    $authRole = trim((string) ($authUser->rol ?? ''));
    $authInitials = mb_strtoupper(mb_substr($authName, 0, 2, 'UTF-8'), 'UTF-8');
    $notificationSummary = is_array($notificationSummary ?? null) ? $notificationSummary : [];
    $notificationCount = (int) ($notificationSummary['total'] ?? 0);
    $notificationItems = is_array($notificationSummary['items'] ?? null) ? $notificationSummary['items'] : [];
    $notificationEmptyMessage = (string) ($notificationSummary['empty_message'] ?? 'No tienes notificaciones pendientes.');

    $tiSidebarEntries = [
        [
            'type' => 'link',
            'label' => 'Resumen de mantenimientos',
            'route' => 'panel.reportes',
            'icon' => 'DB',
        ],
        [
            'type' => 'link',
            'label' => 'Inventario',
            'route' => 'panel.usuarios',
            'icon' => 'laptop',
        ],
        [
            'type' => 'group',
            'label' => 'Gesti&oacute;n de mantenimientos',
            'icon' => 'OP',
            'items' => [
                ['label' => 'Pendientes por programar', 'route' => 'panel.proximos', 'icon' => 'PX'],
                ['label' => 'Mantenimientos programados', 'route' => 'panel.programados', 'icon' => 'PG'],
                ['label' => 'Mantenimientos realizados', 'route' => 'panel.hechos', 'icon' => 'HE'],
            ],
        ],
    ];

    $configSidebarEntries = [
        ['type' => 'link', 'label' => 'Usuarios', 'route' => 'panel.configuracion.cuentas', 'icon' => 'US', 'permission' => 'manage-access-accounts'],
        ['type' => 'link', 'label' => 'Gestión de estados', 'route' => 'panel.configuracion.estados', 'icon' => 'GE', 'permission' => 'access-panel'],
        ['type' => 'link', 'label' => 'Técnicos', 'route' => 'panel.configuracion.tecnicos', 'icon' => 'TE', 'permission' => 'access-panel'],
    ];

    $sgiSidebarEntries = [
        ['type' => 'link', 'label' => 'Resumen de intervenciones', 'route' => 'sgi.dashboard', 'icon' => 'DB'],
        ['type' => 'link', 'label' => 'Cronograma', 'route' => 'sgi.index', 'icon' => 'CR'],
        ['type' => 'link', 'label' => 'Inventario por ubicación', 'route' => 'sgi.spaces.index', 'icon' => 'laptop'],
        ['type' => 'group', 'label' => 'Gestión de actividades', 'icon' => 'OP', 'items' => [
            ['label' => 'Por programar', 'route' => 'sgi.upcoming', 'icon' => 'PX'],
            ['label' => 'Programadas', 'route' => 'sgi.programmed', 'icon' => 'PG'],
            ['label' => 'Ejecutadas', 'route' => 'sgi.executed', 'icon' => 'HE'],
        ]],
    ];
    $sidebarEntries = $module === 'sgi' ? $sgiSidebarEntries : ($module === 'config' ? $configSidebarEntries : $tiSidebarEntries);
    $activeMenuLabel = '';
    $activeItemLabel = '';
    foreach ($sidebarEntries as $entry) {
        if (($entry['type'] ?? 'link') === 'link') {
            if (!empty($entry['route']) && $currentRoute === $entry['route']) {
                $activeMenuLabel = html_entity_decode($entry['label'], ENT_QUOTES, 'UTF-8');
                $activeItemLabel = html_entity_decode($entry['label'], ENT_QUOTES, 'UTF-8');
                break;
            }
            continue;
        }

        foreach ($entry['items'] as $item) {
            if (!empty($item['route']) && $currentRoute === $item['route']) {
                $activeMenuLabel = html_entity_decode($entry['label'], ENT_QUOTES, 'UTF-8');
                $activeItemLabel = html_entity_decode($item['label'], ENT_QUOTES, 'UTF-8');
                break 2;
            }
        }
    }

    $contextTitle = trim((string) ($pageTitle !== '' ? $pageTitle : ($activeItemLabel !== '' ? $activeItemLabel : 'Panel')));
    $normalizeHeading = static fn ($text) => mb_strtolower(trim(html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 'UTF-8');
@endphp

@include('panel.partials.panel-assets')

<aside class="app-sidebar" id="app-sidebar" data-app-sidebar aria-label="Navegaci&oacute;n principal del panel">
    <div class="app-sidebar-brand">
        <a class="app-brand-link" href="{{ route($homeRoute) }}" aria-label="Mantenimientos, inicio del módulo actual">
            <span class="app-brand-mark" aria-hidden="true">@include('panel.partials.sidebar-icon',['name'=>'tools'])</span>
            <span class="app-brand-copy">
                <strong>Mantenimientos</strong>
                <span>Tecnología e inspección</span>
            </span>
        </a>
        <button
            type="button"
            class="app-icon-button app-sidebar-close"
            data-app-sidebar-close
            aria-label="Cerrar men&uacute;"
        >
            <span aria-hidden="true">x</span>
        </button>
    </div>

    @include('panel.partials.module-switch')
    @include('panel.partials.content-presentation')
    <nav class="app-sidebar-nav" aria-label="Navegación principal">
        @foreach (['ti' => ['label' => 'Mantenimientos TI', 'icon' => 'laptop', 'permission' => 'access-panel', 'entries' => $tiSidebarEntries], 'sgi' => ['label' => 'Mantenimiento e inspección SGI', 'icon' => 'shield', 'permission' => 'sgi.read', 'entries' => $sgiSidebarEntries], 'config' => ['label' => 'Configuración', 'icon' => 'CF', 'permission' => 'manage-access-accounts', 'entries' => $configSidebarEntries]] as $sidebarModule => $moduleMenu)
        @can($moduleMenu['permission'])
        <section class="app-module-group {{ $module === $sidebarModule ? 'app-module-group--active' : '' }}" data-app-module-group>
            <button type="button" class="app-module-trigger" data-app-module-toggle
                aria-expanded="{{ $module === $sidebarModule ? 'true' : 'false' }}"
                aria-controls="app-module-panel-{{ $sidebarModule }}"
                aria-label="{{ $module === $sidebarModule ? 'Contraer' : 'Desplegar' }} {{ $moduleMenu['label'] }}"
                data-module-label="{{ $moduleMenu['label'] }}"
                title="{{ $moduleMenu['label'] }}">
                <span class="app-module-heading">@include('panel.partials.sidebar-icon',['name'=>$moduleMenu['icon']])<span class="app-module-label">{{ $moduleMenu['label'] }}</span></span>
                <span class="app-module-action" data-app-module-action aria-hidden="true">{{ $module === $sidebarModule ? 'Ocultar opciones' : 'Ver opciones' }}</span>
            </button>
            <div class="app-module-panel" id="app-module-panel-{{ $sidebarModule }}" data-app-module-panel @if ($module !== $sidebarModule) hidden @endif>
            <div class="app-nav-root-list" aria-label="Opciones {{ $moduleMenu['label'] }}">
            @foreach ($moduleMenu['entries'] as $entry)
                @if (($entry['type'] ?? 'link') === 'link' && !empty($entry['route']) && Route::has($entry['route']) && (empty($entry['permission']) || \Illuminate\Support\Facades\Gate::allows($entry['permission'])))
                    <a
                        href="{{ $sidebarModule === 'ti' && $periodoQuery !== [] ? route($entry['route'], $periodoQuery) : route($entry['route']) }}"
                        class="app-nav-link app-nav-link--root {{ $currentRoute === $entry['route'] ? 'app-nav-link--active' : '' }}"
                        data-app-sidebar-link
                        @if ($sidebarModule === 'sgi' && $currentRoute === 'sgi.index') data-app-sgi-overview @endif
                        title="{!! $entry['label'] !!}"
                        @if ($currentRoute === $entry['route']) aria-current="page" @endif
                    >
                        @include('panel.partials.sidebar-icon',['name'=>$entry['icon']])<span class="app-nav-label">{!! $entry['label'] !!}</span>
                    </a>
                @elseif (($entry['type'] ?? 'link') === 'group')
                    @php
                        $menuActive = collect($entry['items'])->contains(static function ($item) use ($currentRoute) {
                            return !empty($item['route']) && $currentRoute === $item['route'];
                        });
                        $menuId = 'app-sidebar-group-' . $sidebarModule . '-' . $loop->index;
                    @endphp
                    <section class="app-nav-group {{ $menuActive ? 'app-nav-group--active' : '' }}" data-app-nav-group>
                        <button
                            type="button"
                            class="app-nav-group-trigger"
                            data-app-nav-toggle
                            aria-expanded="{{ $menuActive ? 'true' : 'false' }}"
                            aria-controls="{{ $menuId }}"
                            title="{!! $entry['label'] !!}"
                        >
                            @include('panel.partials.sidebar-icon',['name'=>$entry['icon']])<span class="app-nav-label">{!! $entry['label'] !!}</span>
                            <span class="app-nav-disclosure-copy" data-app-nav-action>{{ $menuActive ? 'Ocultar' : 'Ver' }}</span>
                        </button>

                        <div class="app-nav-panel" id="{{ $menuId }}" data-app-nav-panel @if(!$menuActive) hidden @endif>
                            @foreach ($entry['items'] as $item)
                                @if (!empty($item['route']) && Route::has($item['route']) && (empty($item['permission']) || \Illuminate\Support\Facades\Gate::allows($item['permission'])))
                                    <a
                                        href="{{ $periodoQuery !== [] ? route($item['route'], $periodoQuery) : route($item['route']) }}"
                                        class="app-nav-link {{ $currentRoute === $item['route'] ? 'app-nav-link--active' : '' }}"
                                        data-app-sidebar-link
                                        title="{!! $item['label'] !!}"
                                        @if ($currentRoute === $item['route']) aria-current="page" @endif
                                    >
                                        @include('panel.partials.sidebar-icon',['name'=>$item['icon']])<span class="app-nav-label">{!! $item['label'] !!}</span>
                                    </a>
                                @else
                                    <span class="app-nav-link app-nav-link--disabled" title="{!! $item['label'] !!}">
                                        <span class="app-nav-label">{!! $item['label'] !!}</span>
                                        <span class="app-nav-meta">Pr&oacute;ximamente</span>
                                    </span>
                                @endif
                            @endforeach
                        </div>
                    </section>
                @endif
            @endforeach
        </div>
            </div>
        </section>
        @endcan
        @endforeach
    </nav>

    <div class="app-sidebar-user-shell">
        <span class="app-sidebar-user" aria-label="Usuario autenticado">
            <span class="app-user-avatar" aria-hidden="true">{{ $authInitials }}</span>
            <span class="app-user-copy">
                <span class="app-user-name">{{ $authName }}</span>
            </span>
        </span>
    </div>
</aside>

<div class="app-sidebar-backdrop" data-app-sidebar-backdrop hidden></div>

<header class="app-topbar" data-app-topbar data-topbar>
    <div class="app-topbar-left">
        <button
            type="button"
            class="app-icon-button app-sidebar-toggle"
            data-app-sidebar-toggle
            aria-controls="app-sidebar"
            aria-expanded="false"
            aria-label="Contraer panel lateral"
        >
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M9 4v16"/><path class="app-panel-direction" d="m16 9-3 3 3 3"/></svg>
        </button>
        @if ($showModuleContext)
            <div class="app-context">
                <strong>{{ $contextTitle }}</strong>
                @if ($pageSubtitle !== '' && $normalizeHeading($pageSubtitle) !== $normalizeHeading($contextTitle))
                    <span>{{ $pageSubtitle }}</span>
                @endif
            </div>
        @endif
    </div>

    <div class="app-topbar-right">
        @if ($showSearch && $searchAction !== '')
            <form class="app-topbar-search" method="GET" action="{{ $searchAction }}">
                <span class="app-search-icon" aria-hidden="true">&#128269;</span>
                <input type="text" name="{{ $searchName }}" value="{{ $searchValue }}" placeholder="{{ $searchPlaceholder }}" aria-label="{{ $searchLabel }}">
                @foreach ($periodoQuery as $clave => $valor)
                    <input type="hidden" name="{{ $clave }}" value="{{ $valor }}">
                @endforeach
            </form>
        @endif

        @if($module === 'ti')
        <div class="app-notifications-menu" data-topbar-menu>
            <button
                type="button"
                class="app-notifications-trigger"
                data-topbar-toggle
                aria-expanded="false"
                aria-controls="app-notifications-panel"
                aria-label="Abrir notificaciones"
                title="Notificaciones"
            >
                <span class="app-notifications-bell" aria-hidden="true">&#128276;</span>
                <span class="app-notifications-label">Notificaciones</span>
                @if ($notificationCount > 0)
                    <span class="app-notifications-count" aria-label="{{ $notificationCount }} notificaciones pendientes">{{ $notificationCount }}</span>
                @endif
            </button>

            <div class="app-notifications-panel" id="app-notifications-panel" data-topbar-panel hidden>
                <div class="app-notifications-panel-head">
                    <strong>Notificaciones</strong>
                    <span>Resumen operativo</span>
                </div>

                @if ($notificationCount <= 0 || $notificationItems === [])
                    <div class="app-notifications-empty">
                        <strong>{{ $notificationEmptyMessage }}</strong>
                        <p>Cuando existan vencidos, pr&oacute;ximos o programados para hoy, aparecer&aacute;n aqu&iacute;.</p>
                    </div>
                @else
                    <div class="app-notifications-list">
                        @foreach ($notificationItems as $notification)
                            <article class="app-notification-item app-notification-item--{{ $notification['tone'] ?? 'neutral' }}">
                                <div class="app-notification-item-copy">
                                    <strong>{{ $notification['title'] ?? '' }}</strong>
                                    <p>{{ $notification['description'] ?? '' }}</p>
                                </div>

                                @if (!empty($notification['route']) && Route::has($notification['route']))
                                    <a
                                        class="app-notification-action"
                                        href="{{ $periodoQuery !== [] ? route($notification['route'], $periodoQuery) : route($notification['route']) }}"
                                        data-app-sidebar-link
                                    >
                                        {{ $notification['link_label'] ?? 'Ver' }}
                                    </a>
                                @endif
                            </article>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        @endif
        @if (Route::has('logout'))
            <form method="POST" action="{{ route('logout') }}" class="app-logout-form">
                @csrf
                <button class="btn btn-ghost app-logout-button" type="submit">Cerrar sesi&oacute;n</button>
            </form>
        @endif
    </div>

</header>
