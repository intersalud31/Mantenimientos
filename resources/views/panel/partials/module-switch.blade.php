<style>
    body.dashboard-modern .app-sidebar { box-shadow: none; gap: 20px; }
    body.dashboard-modern .app-sidebar-symbol { width: 20px; height: 20px; flex: 0 0 20px; }
    body.dashboard-modern .app-brand-mark .app-sidebar-symbol { width: 23px; height: 23px; }
    body.dashboard-modern .app-sidebar .app-brand-copy strong { font-size: 1rem; }
    body.dashboard-modern .app-sidebar .app-brand-copy > span { font-size: .73rem; }
    body.dashboard-modern .app-module-group { margin-bottom: 22px; }
    body.dashboard-modern .app-module-trigger {
        display: flex; flex-direction: column; align-items: flex-start; gap: 5px; width: 100%; min-height: 64px;
        padding: 10px; border: 0; border-radius: 6px;
        background: transparent; color: #d1d5db; font: inherit; text-align: left; cursor: pointer;
    }
    body.dashboard-modern .app-module-trigger:hover { background: #ffffff0c; color: #fff; }
    body.dashboard-modern .app-module-trigger[aria-expanded="true"] { color: #93c5fd; }
    body.dashboard-modern .app-module-heading { display: flex; align-items: center; gap: 10px; }
    body.dashboard-modern .app-module-label { min-width: 0; font-size: .88rem; font-weight: 700; line-height: 1.4; }
    body.dashboard-modern .app-module-action { margin-left: 30px; font-size: .72rem; font-weight: 500; line-height: 1.4; color: #b6c0ce; }
    body.dashboard-modern .app-module-panel .app-nav-label { white-space: normal; overflow: visible; text-overflow: clip; }
    body.dashboard-modern .app-module-panel { margin-left: 19px; padding: 4px 0 2px 10px; border-left: 1px solid #ffffff20; }
    body.dashboard-modern .app-sidebar-nav .app-nav-root-list { gap: 2px; }
    body.dashboard-modern .app-sidebar-nav .app-nav-link,
    body.dashboard-modern .app-sidebar-nav .app-nav-group-trigger { min-height: 44px; border: 0; border-radius: 5px; background: transparent; gap: 10px; padding: 10px; box-shadow: none; color: #cdd3dc; }
    body.dashboard-modern .app-sidebar-nav .app-nav-label { font-size: .85rem; font-weight: 500; }
    body.dashboard-modern .app-sidebar-nav .app-nav-link:hover,
    body.dashboard-modern .app-sidebar-nav .app-nav-group-trigger:hover { background: #ffffff0c; color: #fff; }
    body.dashboard-modern .app-sidebar-nav .app-nav-link--active { background: #2563eb26; color: #fff; box-shadow: inset 3px 0 #60a5fa; }
    body.dashboard-modern .app-sidebar-nav .app-nav-link--active .app-nav-label { font-weight: 700; }
    body.dashboard-modern .app-sidebar-nav .app-nav-group-trigger[aria-expanded="true"] { color: #93c5fd; }
    body.dashboard-modern .app-sidebar-nav .app-nav-panel { margin-left: 19px; padding-left: 10px; border-left: 1px solid #ffffff20; gap: 2px; }
    body.dashboard-modern .app-nav-disclosure-copy { margin-left: auto; font-size: .7rem; color: #b6c0ce; }
    body.dashboard-modern .app-sidebar button:focus-visible,
    body.dashboard-modern .app-sidebar a:focus-visible { outline: 2px solid #93c5fd; outline-offset: -2px; }
    body.dashboard-modern .app-sidebar .app-sidebar-user { border: 0; background: transparent; box-shadow: none; }
    body.dashboard-modern .app-module-panel[hidden],
    body.dashboard-modern .app-module-panel [hidden] { display: none !important; }
    body.dashboard-modern.app-sidebar-collapsed .app-sidebar { width: 210px; align-items: stretch; }
    body.dashboard-modern.app-sidebar-collapsed .app-module-label,
    body.dashboard-modern.app-sidebar-collapsed .app-nav-label { display: block !important; }
    body.dashboard-modern.app-sidebar-collapsed .app-nav-root-list { display: grid !important; }
    body.dashboard-modern.app-sidebar-collapsed .app-module-panel:not([hidden]) { display: block !important; }
    body.dashboard-modern.app-sidebar-collapsed .app-nav-panel:not([hidden]) { display: grid !important; }
    body.dashboard-modern.app-sidebar-collapsed .app-module-trigger,
    body.dashboard-modern.app-sidebar-collapsed .app-nav-group-trigger,
    body.dashboard-modern.app-sidebar-collapsed .app-nav-link { justify-content: flex-start; padding: 9px 11px; }
    body.dashboard-modern.app-sidebar-collapsed .app-module-trigger { align-items: flex-start; }
    body.dashboard-modern.app-sidebar-collapsed .app-sidebar-nav .app-nav-panel:not([hidden]) { display: grid !important; }
</style>
