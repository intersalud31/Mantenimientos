<style>
    /* Shared content rhythm for TI and SGI; navigation and metric values keep their own scale. */
    body.dashboard-modern {
        --content-space: 20px;
        --content-card-space: 20px;
        --content-field-gap: 16px;
    }
    body.dashboard-modern main.wrap { min-width: 0; }
    body.dashboard-modern table .table-row-number {
        width: 3rem; min-width: 3rem; text-align: center; white-space: nowrap;
        overflow-wrap: normal; font-variant-numeric: tabular-nums; color: #64748b;
    }
    body.dashboard-modern main.wrap > .module-header,
    body.dashboard-modern main.wrap > .topline { margin: 0 0 var(--content-space); align-items: flex-start; gap: 16px; }
    body.dashboard-modern main.wrap .module-header .module-header-title,
    body.dashboard-modern main.wrap > .topline h1 {
        margin: 0; font-size: clamp(1.65rem, 2.5vw, 2rem) !important; font-weight: 700; line-height: 1.2 !important; letter-spacing: -.025em;
    }
    body.dashboard-modern .module-header-subtitle { margin: 8px 0 0; font-size: .9375rem; line-height: 1.6; }
    body.dashboard-modern main.wrap > .card { margin-block: 0 var(--content-space); }
    body.dashboard-modern main.wrap > .card,
    body.dashboard-modern main.wrap > section.panel-card { padding: var(--content-card-space); }
    body.dashboard-modern main.wrap.reportes-stack,
    body.dashboard-modern main.wrap.equipment-page { gap: var(--content-space); }
    body.dashboard-modern main.wrap.reportes-stack > .module-header,
    body.dashboard-modern main.wrap.equipment-page > .module-header,
    body.dashboard-modern main.wrap.reportes-stack > .card,
    body.dashboard-modern main.wrap.equipment-page > .card { margin-block: 0; }
    body.dashboard-modern .panel-card-header { gap: 16px; margin-bottom: 16px; align-items: flex-start; }
    body.dashboard-modern .panel-section-title,
    body.dashboard-modern .panel-card > h2,
    body.dashboard-modern .card > h2 { margin: 0; font-size: 1.125rem; line-height: 1.4; font-weight: 650; letter-spacing: -.01em; }
    body.dashboard-modern .panel-section-subtitle { margin: 6px 0 0; font-size: .875rem; line-height: 1.6; }
    body.dashboard-modern .panel-card > h2 + p { margin: 6px 0 16px; line-height: 1.6; }
    body.dashboard-modern .panel-filter-grid,
    body.dashboard-modern .user-modal-grid { gap: var(--content-field-gap); align-items: start; }
    body.dashboard-modern .panel-filter-grid { align-items: end; }
    body.dashboard-modern .field > label { margin-bottom: 6px; line-height: 1.4; }
    body.dashboard-modern .panel-table th,
    body.dashboard-modern .panel-table td { padding: 12px 14px; line-height: 1.5; vertical-align: top; }
    body.dashboard-modern .panel-table-shell { max-width: 100%; }
    body.dashboard-modern .card > h2 + .sgi-scroll,
    body.dashboard-modern .card > h2 + .panel-table-shell { margin-top: 16px; }
    body.dashboard-modern #sgi-content > [role="status"]:not(:has(*)) { display: none; }
    @media (max-width: 640px) {
        body.dashboard-modern { --content-space: 16px; --content-card-space: 16px; }
        body.dashboard-modern .panel-card-header { flex-wrap: wrap; }
        body.dashboard-modern .panel-table th,
        body.dashboard-modern .panel-table td { padding: 10px 12px; }
    }
</style>
