<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Configuración</title>
    @include('panel.partials.dashboard-modern-styles')
    @include('panel.partials.hechos-saas-overrides')
    @include('panel.partials.usuarios-saas-overrides')
    <style>
        body.dashboard-modern .state-management-shell {
            display: grid;
            gap: 16px;
        }

        body.dashboard-modern .state-management-shell,
        body.dashboard-modern .state-management-shell input,
        body.dashboard-modern .state-management-shell select,
        body.dashboard-modern .state-management-shell textarea,
        body.dashboard-modern .state-management-shell button,
        body.dashboard-modern .state-management-shell label {
            font-family: inherit;
        }

        body.dashboard-modern .state-management-shell .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }

        body.dashboard-modern .state-management-summary {
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) repeat(3, minmax(0, .75fr));
            gap: 0;
            padding: 16px;
            overflow: hidden;
            border: 1px solid #dfe7f2;
            border-radius: 20px;
            background: linear-gradient(180deg, #fff, #f8fbff);
        }

        body.dashboard-modern .state-management-summary-main {
            display: grid;
            gap: 8px;
            padding: 4px 22px 4px 0;
            min-width: 0;
            align-content: center;
        }

        body.dashboard-modern .state-management-summary-main h3 {
            margin: 0;
            color: #0f172a;
            font-size: 1.12rem;
            font-weight: 700;
            line-height: 1.2;
            letter-spacing: -.02em;
        }

        body.dashboard-modern .state-management-summary-intro {
            margin: 0;
            color: #64748b;
            font-size: .95rem;
            line-height: 1.5;
        }

        body.dashboard-modern .state-management-summary-main > .muted {
            display: none;
        }

        body.dashboard-modern .state-management-summary-meta-list {
            display: grid;
            grid-column: 2 / -1;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            min-width: 0;
            border-left: 1px solid #edf2f7;
        }

        body.dashboard-modern .state-management-summary-meta {
            display: grid;
            gap: 6px;
            padding: 10px 20px;
            min-width: 0;
            align-content: center;
        }

        body.dashboard-modern .state-management-summary-meta + .state-management-summary-meta {
            border-left: 1px solid #edf2f7;
        }

        body.dashboard-modern .state-management-summary-label {
            margin: 0;
            color: #64748b;
            font-size: .82rem;
            font-weight: 700;
            line-height: 1.35;
        }

        body.dashboard-modern .state-management-summary-value {
            margin: 0;
            color: #0f172a;
            font-size: .96rem;
            font-weight: 600;
            line-height: 1.4;
        }

        body.dashboard-modern .state-management-options {
            display: grid;
            gap: 10px;
            margin: 0;
            padding: 0;
            border: 0;
            min-width: 0;
        }

        body.dashboard-modern .state-management-options legend {
            padding: 0;
        }

        body.dashboard-modern .state-management-option {
            display: grid;
            grid-template-columns: 20px minmax(0, 1fr) auto;
            align-items: center;
            gap: 14px;
            min-height: 72px;
            padding: 14px 16px;
            border: 1px solid #dfe7f2;
            border-radius: 18px;
            background: #fff;
            cursor: pointer;
            transition: border-color .16s ease, background-color .16s ease, box-shadow .16s ease;
        }

        body.dashboard-modern .state-management-option:hover {
            border-color: #cbd5e1;
            background: #f8fbff;
        }

        body.dashboard-modern .state-management-option:focus-within {
            border-color: #93c5fd;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, .10);
        }

        body.dashboard-modern .state-management-option--selected {
            border-color: #2563eb;
            background: #f8fbff;
            box-shadow: 0 8px 20px rgba(37, 99, 235, .08);
        }

        body.dashboard-modern .state-management-option--current {
            background: #f8fafc;
            cursor: not-allowed;
        }

        body.dashboard-modern .state-management-option--current:hover {
            border-color: #dfe7f2;
            background: #f8fafc;
            box-shadow: none;
        }

        body.dashboard-modern .state-management-radio {
            width: 16px;
            height: 16px;
            margin: 0;
            accent-color: #2563eb;
        }

        body.dashboard-modern .state-management-option--current .state-management-radio {
            pointer-events: none;
        }

        body.dashboard-modern .state-management-content {
            display: grid;
            gap: 4px;
            min-width: 0;
        }

        body.dashboard-modern .state-management-title {
            margin: 0;
            color: #0f172a;
            font-size: .98rem;
            font-weight: 700;
            line-height: 1.35;
            letter-spacing: -.01em;
        }

        body.dashboard-modern .state-management-description {
            margin: 0;
            color: #64748b;
            font-size: .92rem;
            line-height: 1.5;
        }

        body.dashboard-modern .state-management-option-badge {
            justify-self: end;
        }

        body.dashboard-modern .state-management-search-results {
            display: grid;
            gap: 10px;
        }

        body.dashboard-modern .state-management-search-option {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            width: 100%;
            padding: 14px 16px;
            border: 1px solid #dfe7f2;
            border-radius: 16px;
            background: #fff;
            color: #0f172a;
            text-align: left;
            cursor: pointer;
            transition: border-color .16s ease, background-color .16s ease, box-shadow .16s ease;
        }

        body.dashboard-modern .state-management-search-option:hover,
        body.dashboard-modern .state-management-search-option:focus-visible {
            border-color: #93c5fd;
            background: #f8fbff;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, .10);
            outline: none;
        }

        body.dashboard-modern .state-management-search-option-main {
            display: grid;
            gap: 4px;
            min-width: 0;
        }

        body.dashboard-modern .state-management-search-option-title {
            color: #0f172a;
            font-size: .98rem;
            font-weight: 600;
            line-height: 1.35;
        }

        body.dashboard-modern .state-management-search-option-meta {
            color: #64748b;
            font-size: .92rem;
            line-height: 1.45;
        }

        body.dashboard-modern .state-management-fields {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
            align-items: end;
        }

        body.dashboard-modern .state-management-fields .state-management-fields-full,
        body.dashboard-modern .state-management-fields .maintenance-modal-full {
            grid-column: 1 / -1;
        }

        body.dashboard-modern .state-management-actions {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 2px;
        }

        body.dashboard-modern .state-management-actions .btn {
            min-width: 220px;
        }

        body.dashboard-modern .state-management-shell .config-revert-form {
            display: grid;
            gap: 16px;
        }

        body.dashboard-modern .state-management-shell .config-revert-grid,
        body.dashboard-modern .state-management-shell .config-revert-actions,
        body.dashboard-modern .state-management-shell .field-actions.config-revert-actions,
        body.dashboard-modern .state-management-shell .panel-card {
            margin-top: 0;
        }

        @media (max-width: 1024px) {
            body.dashboard-modern .state-management-summary,
            body.dashboard-modern .state-management-summary-meta-list,
            body.dashboard-modern .state-management-fields {
                grid-template-columns: 1fr;
            }

            body.dashboard-modern .state-management-summary-main,
            body.dashboard-modern .state-management-summary-meta-list {
                grid-column: 1;
            }

            body.dashboard-modern .state-management-summary-main {
                padding: 0 0 14px;
            }

            body.dashboard-modern .state-management-summary-meta-list {
                border-left: 0;
                border-top: 1px solid #edf2f7;
            }

            body.dashboard-modern .state-management-summary-meta + .state-management-summary-meta {
                border-left: 0;
                border-top: 1px solid #edf2f7;
            }
        }

        @media (max-width: 720px) {
            body.dashboard-modern .state-management-option {
                grid-template-columns: 20px minmax(0, 1fr);
                align-items: start;
            }

            body.dashboard-modern .state-management-option-badge {
                grid-column: 2;
                justify-self: start;
            }

            body.dashboard-modern .state-management-search-option {
                align-items: flex-start;
                flex-direction: column;
            }

            body.dashboard-modern .state-management-actions .btn {
                width: 100%;
                min-width: 0;
            }
        }
        body.dashboard-modern .state-page .state-management-live-search { background:#fff; padding:20px; border:1px solid #dfe7f2; border-radius:14px 14px 0 0; margin:0; }
        body.dashboard-modern .state-page .state-management-summary { border-radius:0 0 14px 14px; border-top:0; padding:16px 20px; background:#fff; }
        body.dashboard-modern .state-page .state-management-shell { gap:16px; }
        body.dashboard-modern .state-page .config-revert-form { background:#fff; border:1px solid #dfe7f2; border-radius:14px; padding:20px; }
        body.dashboard-modern .state-page .state-management-option { grid-template-columns:20px minmax(0,1fr); min-height:60px; padding:12px; border-radius:10px; box-shadow:none; }
        body.dashboard-modern .state-page .state-management-summary-intro { display:none; }
        body.dashboard-modern .state-page .state-management-actions { display:flex; justify-content:flex-end; margin-top:16px; }
        body.dashboard-modern .state-page [data-state-fields] { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; grid-column:1 / -1; }
        body.dashboard-modern .state-page [data-state-fields][hidden] { display:none; }
        body.dashboard-modern .state-page .state-management-actions { grid-column:1 / -1; }
        @media(max-width:640px) { body.dashboard-modern .state-page [data-state-fields],body.dashboard-modern .state-page .state-management-fields { grid-template-columns:1fr; } }
        body.dashboard-modern .state-page .state-management-summary-meta-list,body.dashboard-modern .state-page .state-management-summary-meta { border:0; }
        body.dashboard-modern .state-page .config-empty-callout { background:#fff; padding:16px 20px; margin:0; border:1px solid #dfe7f2; border-top:0; border-radius:0 0 14px 14px; }
    </style>
</head>
<body class="dashboard-modern">
    @php
        $currentRoute = request()->route()?->getName() ?? 'panel.configuracion';
        $esRutaEstados = $currentRoute === 'panel.configuracion.estados';
        $mostrarTecnicos = in_array($currentRoute, ['panel.configuracion', 'panel.configuracion.tecnicos'], true);
        $mostrarEstados = !$mostrarTecnicos;
        $tituloConfiguracion = $mostrarTecnicos ? 'Técnicos' : 'Gestión de estados';
        $subtituloConfiguracion = $esRutaEstados
            ? 'Busca un usuario o equipo, revisa su estado vigente y aplica solo transiciones seguras del semestre actual.'
            : 'Gestión del estado de los mantenimientos.';
    @endphp
    @include('panel.partials.topbar-saas', [
        'activeRoute' => $currentRoute,
        'pageTitle' => $tituloConfiguracion,
        'pageSubtitle' => $subtituloConfiguracion,
        'periodoConsulta' => $periodoConsulta ?? null,
        'showModuleContext' => false,
    ])

    @php
        $tecnicosActivos = collect($tecnicos ?? []);
        $totalTecnicosActivos = $tecnicosActivos->count();
        $busquedaUsuario = trim((string) old('busqueda_usuario', $busquedaUsuario ?? ''));
        $estadoDestinoSeleccionado = trim((string) old('estado_destino', $estadoDestino ?? ''));
        $usuarioResueltoNombre = trim((string) ($usuarioResuelto['nombre'] ?? ''));
        $usuarioResueltoCodigo = (int) ($usuarioResuelto['codigo_activo'] ?? 0);
        $usuarioConfirmado = $usuarioResueltoNombre !== '' && $usuarioResueltoCodigo > 0;
        $estadoActual = is_array($reversionAnalisis ?? null) ? ($reversionAnalisis['estado_actual']['valor'] ?? null) : null;
        $estadoActualEtiqueta = is_array($reversionAnalisis ?? null) ? ($reversionAnalisis['estado_actual']['etiqueta'] ?? 'Sin estado') : 'Sin estado';
        $periodoActualEtiqueta = is_array($reversionAnalisis ?? null) ? ($reversionAnalisis['periodo']['etiqueta'] ?? '') : '';
        $destinos = collect($reversionAnalisis['destinos'] ?? []);
        $requiereProgramacion = in_array($estadoDestinoSeleccionado, ['programado', 'ejecutado'], true);
        $requiereEjecucion = $estadoDestinoSeleccionado === 'ejecutado';
        $currentConfigRoute = $currentRoute ?? 'panel.configuracion';
    @endphp

    <main class="wrap state-page">
        <section class="module-header" aria-label="Configuración">
            <div class="module-header-copy">
                <h1 class="module-header-title">{{ $tituloConfiguracion }}</h1>
            </div>
        </section>

        @if (session('panel_message'))
            <section>
                <div class="notice">{{ session('panel_message') }}</div>
            </section>
        @endif

        @if (session('panel_error'))
            <section>
                <div class="notice error">{{ session('panel_error') }}</div>
            </section>
        @endif

        @if ($mostrarTecnicos)
            <section class="card panel-card">
                <h2 class="panel-section-title">Registrar técnico</h2>
                <form method="POST" action="{{ route('panel.tecnicos.crear') }}">
                    @csrf
                    <input type="hidden" name="return_url" value="{{ request()->fullUrl() }}">
                    <label for="nombre_tecnico">Nombre del técnico</label>
                    <input id="nombre_tecnico" type="text" name="nombre_tecnico" maxlength="150" value="{{ old('nombre_tecnico') }}" required>
                    @error('nombre_tecnico')<span class="field-error">{{ $message }}</span>@enderror
                    <button class="btn btn-primary" type="submit">Guardar técnico</button>
                </form>
            </section>
            <section class="card panel-card">
                <h2 class="panel-section-title">Técnicos activos</h2>
                @forelse ($tecnicosActivos as $tecnico)
                    <p>{{ $tecnico['nombre'] }}</p>
                @empty
                    <p class="muted">Aún no hay técnicos activos.</p>
                @endforelse
            </section>
        @endif

        @if ($mostrarEstados)
            <section class="config-section" id="configuracion-reversion">
                <form
                    method="GET"
                    action="{{ route($currentConfigRoute) }}"
                    class="panel-live-search state-management-live-search"
                    data-config-search-form
                    data-config-search-endpoint="{{ route('panel.configuracion.buscar') }}"
                    data-config-search-debounce="400"
                >
                    <input type="hidden" name="page" value="1">
                    <input type="hidden" name="codigo_activo" value="{{ $codigoActivo ?? 0 }}" data-config-search-selected-code>

                    <label class="panel-filter-field panel-filter-field--search panel-live-search-field" for="busqueda_usuario">
                        <span>Buscar equipo</span>
                        <div class="panel-live-search-input-wrap">
                            <input
                                id="busqueda_usuario"
                                type="text"
                                name="busqueda_usuario"
                                value="{{ $busquedaUsuario }}"
                                placeholder="Responsable o código de activo"
                                autocomplete="off"
                                data-config-search-input
                                role="combobox"
                                aria-autocomplete="list"
                                aria-expanded="false"
                                aria-controls="configuracion-reversion-body"
                            >
                            <span class="panel-live-search-loading" data-config-search-loading hidden>Buscando...</span>
                        </div>
                    </label>
                </form>

                <template data-config-search-initial-template>
                    @include('panel.partials.configuracion-gestion-estado-body', [
                        'busquedaUsuario' => '',
                        'estadoDestino' => '',
                        'usuarioResuelto' => null,
                        'reversionAnalisis' => null,
                        'configSearchState' => 'initial',
                        'configSearchMatches' => [],
                        'tecnicos' => $tecnicos,
                    ])
                </template>

                @include('panel.partials.configuracion-gestion-estado-body')

            </section>
        @endif
    </main>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.querySelector('[data-config-search-form]');
            if (!form) {
                return;
            }

            const endpoint = form.dataset.configSearchEndpoint || '';
            const input = form.querySelector('[data-config-search-input]');
            const loading = form.querySelector('[data-config-search-loading]');
            const selectedCodeInput = form.querySelector('[data-config-search-selected-code]');
            const initialTemplate = document.querySelector('[data-config-search-initial-template]');
            let body = document.querySelector('[data-config-search-body]');
            let controller = null;
            let debounceTimer = null;
            let sequence = 0;

            if (!input || !body || endpoint === '') {
                return;
            }

            const syncStateForm = () => {
                const change=body.querySelector('.config-revert-form'); if(!change) return;
                const selected=change.querySelector('[name="estado_destino"]:checked');
                change.querySelectorAll('[data-state-fields]').forEach(section=>{
                    const visible=!!selected && (section.dataset.stateFields==='ejecucion' ? selected.value==='ejecutado' : ['programado','ejecutado'].includes(selected.value));
                    section.hidden=!visible;section.querySelectorAll('input,select,textarea,button').forEach(field=>field.disabled=!visible);
                });
                change.querySelector('[type="submit"]').disabled=!selected;
            };
            document.addEventListener('change',event=>{if(event.target.matches('.config-revert-form [name="estado_destino"]')) syncStateForm();});
            syncStateForm();
            document.addEventListener('submit',async event=>{
                const change=event.target;if(!change.matches('.config-revert-form') || change.dataset.confirmed==='1')return;
                event.preventDefault();if(!change.reportValidity())return;
                const button=change.querySelector('[type="submit"]');button.disabled=true;
                try {
                    const response=await fetch(change.action,{method:'POST',body:new FormData(change),credentials:'same-origin',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
                    const data=await response.json();
                    if(!response.ok || !data.ok) throw new Error(data.mensaje || Object.values(data.errors || {}).flat().join(' ') || 'No fue posible revisar el cambio.');
                    if(!change.isConnected) return;
                    const preview=data.preview;
                    const labels={no_programado:'Pendiente por programar',programado:'Programado',ejecutado:'Realizado'};
                    const message='Equipo: '+change.querySelector('[name="codigo_activo"]').value+'\nResponsable: '+(preview.usuario.nombre || '')+'\nEstado actual: '+labels[preview.estado_actual.valor]+'\nNuevo estado: '+labels[preview.estado_destino.valor]+'\n\n'+preview.consecuencia_funcional+(preview.advertencias?.length ? '\n\n'+preview.advertencias.map(x=>typeof x==='string'?x:JSON.stringify(x)).join('\n') : '');
                    if(!window.confirm(message)) return;
                    for(const [name,value] of Object.entries({preview_hash:preview.hash,confirmar_cambio:'1'})){let input=change.querySelector('[name="'+name+'"]');if(!input){input=document.createElement('input');input.type='hidden';input.name=name;change.append(input);}input.value=value;}
                    change.dataset.confirmed='1';button.disabled=false;change.requestSubmit();
                } catch(error) { let notice=change.querySelector('[data-state-error]');if(!notice){notice=document.createElement('p');notice.className='notice error';notice.setAttribute('role','alert');notice.dataset.stateError='1';change.prepend(notice);}notice.textContent=error.message; }
                finally {if(change.dataset.confirmed!=='1')button.disabled=false;}
            });
            const setLoading = (isLoading) => {
                if (loading) {
                    loading.hidden = !isLoading;
                }
            };

            const restoreInitialBody = () => {
                if (!initialTemplate) {
                    return;
                }

                const wrapper = document.createElement('div');
                wrapper.innerHTML = initialTemplate.innerHTML.trim();
                const nextBody = wrapper.firstElementChild;
                if (!nextBody) {
                    return;
                }

                body.outerHTML = nextBody.outerHTML;
                body = document.querySelector('[data-config-search-body]');
                syncStateForm();
                input.setAttribute('aria-expanded', 'false');
            };

            const shouldSearch = (value) => {
                const trimmed = value.trim();
                if (trimmed === '') {
                    return false;
                }

                if (/^\d+$/.test(trimmed)) {
                    return trimmed.length >= 3;
                }

                return trimmed.length >= 2;
            };

            const replaceBody = (html) => {
                const wrapper = document.createElement('div');
                wrapper.innerHTML = html.trim();
                const nextBody = wrapper.querySelector('[data-config-search-body]') || wrapper.firstElementChild;
                if (!nextBody) {
                    return false;
                }

                body.outerHTML = nextBody.outerHTML;
                body = document.querySelector('[data-config-search-body]');
                syncStateForm();
                input.setAttribute('aria-expanded', body.querySelector('[data-config-search-option]') ? 'true' : 'false');
                return true;
            };

            const focusOptionAt = (index) => {
                if (!body) {
                    return;
                }

                const options = Array.from(body.querySelectorAll('[data-config-search-option]'));
                const target = options[index];
                if (target) {
                    target.focus();
                }
            };

            const runSearch = async ({ query, code = '' }) => {
                const trimmedQuery = query.trim();
                const currentSequence = ++sequence;

                if (controller) {
                    controller.abort();
                }

                controller = new AbortController();
                setLoading(true);

                try {
                    const url = new URL(endpoint, window.location.origin);
                    if (trimmedQuery !== '') {
                        url.searchParams.set('q', trimmedQuery);
                    }
                    if (code !== '') {
                        url.searchParams.set('codigo_activo', code);
                    }

                    const response = await fetch(url.toString(), {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                            'Cache-Control': 'no-cache',
                        },
                        signal: controller.signal,
                    });

                    if (!response.ok) {
                        throw new Error(`HTTP ${response.status}`);
                    }

                    const payload = await response.json();
                    if (currentSequence !== sequence) {
                        return;
                    }

                    if (selectedCodeInput) {
                        selectedCodeInput.value = payload.mode === 'resolved'
                            ? String(payload.codigo_activo || '')
                            : '';
                    }

                    replaceBody(String(payload.html || ''));
                } catch (error) {
                    if (error && error.name === 'AbortError') {
                        return;
                    }

                    console.error('No se pudo actualizar la búsqueda de Configuración.', error);
                } finally {
                    if (currentSequence === sequence) {
                        setLoading(false);
                    }
                }
            };

            const scheduleSearch = () => {
                window.clearTimeout(debounceTimer);
                debounceTimer = window.setTimeout(() => {
                    const value = input.value || '';

                    if (!shouldSearch(value)) {
                        if (controller) {
                            controller.abort();
                        }

                        if (selectedCodeInput) {
                            selectedCodeInput.value = '';
                        }

                        restoreInitialBody();
                        setLoading(false);
                        return;
                    }

                    runSearch({ query: value });
                }, Math.max(300, parseInt(form.dataset.configSearchDebounce || '400', 10) || 400));
            };

            input.addEventListener('input', () => {
                const action=body.querySelector('.config-revert-form [type="submit"]');if(action)action.disabled=true;
                if (selectedCodeInput) {
                    selectedCodeInput.value = '';
                }

                scheduleSearch();
            });

            input.addEventListener('keydown', (event) => {
                if (event.key === 'ArrowDown') {
                    const firstOption = body.querySelector('[data-config-search-option]');
                    if (firstOption) {
                        event.preventDefault();
                        firstOption.focus();
                    }
                    return;
                }

                if (event.key === 'Enter') {
                    event.preventDefault();
                    window.clearTimeout(debounceTimer);

                    if (shouldSearch(input.value || '')) {
                        runSearch({ query: input.value || '' });
                    }
                }
            });

            form.addEventListener('submit', (event) => {
                if (!shouldSearch(input.value || '') && !(selectedCodeInput && selectedCodeInput.value !== '')) {
                    return;
                }

                event.preventDefault();
                window.clearTimeout(debounceTimer);

                if (selectedCodeInput && selectedCodeInput.value !== '') {
                    runSearch({ query: input.value || '', code: selectedCodeInput.value });
                    return;
                }

                runSearch({ query: input.value || '' });
            });

            document.addEventListener('click', (event) => {
                const option = event.target.closest('[data-config-search-option]');
                if (!option || !body || !body.contains(option)) {
                    return;
                }

                event.preventDefault();
                const codigoActivo = String(option.dataset.codigoActivo || '').trim();
                const busquedaLabel = String(option.dataset.busquedaLabel || '').trim();

                if (busquedaLabel !== '') {
                    input.value = busquedaLabel;
                }

                if (selectedCodeInput) {
                    selectedCodeInput.value = codigoActivo;
                }

                window.clearTimeout(debounceTimer);
                runSearch({ query: input.value || busquedaLabel, code: codigoActivo });
            });

            document.addEventListener('keydown', (event) => {
                const option = event.target.closest('[data-config-search-option]');
                if (!option || !body || !body.contains(option)) {
                    return;
                }

                const options = Array.from(body.querySelectorAll('[data-config-search-option]'));
                const index = options.indexOf(option);

                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    focusOptionAt((index + 1) % options.length);
                } else if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    focusOptionAt((index - 1 + options.length) % options.length);
                } else if (event.key === 'Escape') {
                    event.preventDefault();
                    input.focus();
                    input.setAttribute('aria-expanded', 'false');
                } else if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    option.click();
                }
            });
        });
    </script>
</body>
</html>
