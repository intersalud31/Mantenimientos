    <style>
        body.dashboard-modern main.reportes-stack > .module-header { margin-bottom: 0 !important; }
        body.dashboard-modern main.reportes-stack .module-header-title { margin-bottom: 0 !important; }
        body.dashboard-modern main.reportes-stack > .module-header + .reportes-filter-wrap { margin-top: -12px; }
        body.dashboard-modern .reportes-stack {
            display: flex;
            flex-direction: column;
            gap: 18px;
            align-items: stretch;
        }

        body.dashboard-modern .reportes-stack > * {
            width: 100%;
            max-width: 100%;
            min-width: 0;
        }

        body.dashboard-modern .reportes-filter-wrap .panel-filter-card {
            width: 100%;
        }

        body.dashboard-modern .reportes-filter-wrap .panel-filter-grid {
            grid-template-columns: minmax(120px, 160px) minmax(200px, 220px) max-content !important;
            justify-content: start;
            gap: 14px 16px;
            align-items: end;
        }

        body.dashboard-modern .reportes-filter-wrap .panel-filter-actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: flex-start;
            align-items: end;
            gap: 10px;
            align-self: end;
            padding: 0;
        }

        body.dashboard-modern .reportes-filter-wrap .panel-filter-field--narrow {
            width: 100%;
            max-width: none;
            margin: 0;
            text-align: left;
        }

        body.dashboard-modern .reportes-filter-wrap .panel-filter-field input,
        body.dashboard-modern .reportes-filter-wrap .panel-filter-field select,
        body.dashboard-modern .reportes-filter-wrap .panel-filter-actions .btn {
            height: 42px;
            min-height: 42px !important;
            box-sizing: border-box;
        }
        body.dashboard-modern .reportes-filter-wrap .panel-filter-field select { max-width: none; width: 100%; }

        body.dashboard-modern .reportes-summary-text {
            margin: 0;
            color: #475569;
            line-height: 1.65;
        }

        body.dashboard-modern .reportes-module-actions {
            display: flex;
            justify-content: flex-start;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        body.dashboard-modern .reportes-metric-link {
            text-decoration: none;
            color: inherit;
            transition: transform .18s ease, box-shadow .18s ease, background-color .18s ease, border-color .18s ease;
        }

        body.dashboard-modern .reportes-metric-link:hover,
        body.dashboard-modern .reportes-metric-link:focus-visible {
            background: #f8fbff;
            box-shadow: inset 0 0 0 1px rgba(37, 99, 235, .14);
            transform: translateY(-1px);
            outline: none;
        }

        body.dashboard-modern .reportes-compliance {
            padding: 18px 20px;
            border-radius: 20px;
            border: 1px solid #e2e8f0;
            background: #f8fbff;
        }

        body.dashboard-modern .reportes-compliance-top {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            align-items: flex-start;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }

        body.dashboard-modern .reportes-compliance-value {
            margin: 4px 0 0;
            color: #1d4ed8;
            font-size: clamp(2rem, 4vw, 3rem);
            font-weight: 800;
            letter-spacing: -.04em;
            line-height: 1;
        }

        body.dashboard-modern .reportes-compliance-ratio {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: 10px;
            color: #1e293b;
            font-weight: 700;
        }

        body.dashboard-modern .reportes-compliance-note {
            margin: 10px 0 0;
        }

        body.dashboard-modern .reportes-compliance--band {
            margin-top: 18px;
        }

        body.dashboard-modern .reportes-metrics {
            margin-top: 22px;
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            border: 1px solid #e2e8f0;
            border-radius: 22px;
            overflow: hidden;
            background: #fff;
        }

        body.dashboard-modern .reportes-metric {
            padding: 18px 18px 20px;
            border-right: 1px solid #e2e8f0;
            border-bottom: 1px solid #e2e8f0;
            min-width: 0;
        }

        body.dashboard-modern .reportes-metric:nth-child(3n) {
            border-right: 0;
        }

        body.dashboard-modern .reportes-metric:nth-last-child(-n+3) {
            border-bottom: 0;
        }

        body.dashboard-modern .reportes-metric span {
            display: block;
            color: #64748b;
            font-size: .82rem;
            font-weight: 800;
            letter-spacing: 0;
            text-transform: none;
        }

        body.dashboard-modern .reportes-metric strong {
            display: block;
            margin-top: 8px;
            color: #0f172a;
            font-size: 1.7rem;
            line-height: 1;
            letter-spacing: -.03em;
        }

        body.dashboard-modern .reportes-metric p {
            margin: 10px 0 0;
            color: #64748b;
            line-height: 1.5;
        }

        body.dashboard-modern .reportes-metric--primary strong {
            color: #1d4ed8;
        }

        body.dashboard-modern .reportes-metric--success strong {
            color: #059669;
        }

        body.dashboard-modern .reportes-metric--warning strong {
            color: #d97706;
        }

        body.dashboard-modern .reportes-distribution-layout {
            display: grid;
            grid-template-columns: minmax(260px, 340px) minmax(0, 1fr);
            gap: 24px;
            align-items: center;
        }

        body.dashboard-modern .reportes-distribution-chart-wrap {
            display: flex;
            justify-content: center;
            align-items: center;
            min-width: 0;
        }

        body.dashboard-modern .reportes-distribution-chart {
            width: min(100%, 320px);
            height: auto;
            overflow: visible;
        }

        body.dashboard-modern .reportes-distribution-track {
            fill: none;
            stroke: #e2e8f0;
            stroke-width: 24;
        }

        body.dashboard-modern .reportes-distribution-segment {
            fill: none;
            stroke-width: 24;
            stroke-linecap: butt;
            transition: opacity .18s ease, filter .18s ease;
        }

        body.dashboard-modern .reportes-distribution-segment:hover,
        body.dashboard-modern .reportes-distribution-segment:focus-visible {
            opacity: .92;
            filter: brightness(.98);
            outline: none;
        }

        body.dashboard-modern .reportes-distribution-hole {
            fill: #fff;
        }

        body.dashboard-modern .reportes-distribution-total {
            fill: #0f172a;
            font-size: 1.95rem;
            font-weight: 800;
            letter-spacing: -.04em;
            text-anchor: middle;
        }

        body.dashboard-modern .reportes-distribution-caption {
            fill: #64748b;
            font-size: .82rem;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
            text-anchor: middle;
        }

        body.dashboard-modern .reportes-distribution-legend {
            display: grid;
            gap: 12px;
            min-width: 0;
        }

        body.dashboard-modern .reportes-distribution-link {
            display: grid;
            grid-template-columns: auto minmax(0, 1fr) auto;
            gap: 12px;
            align-items: center;
            padding: 14px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            background: #fff;
            color: inherit;
            text-decoration: none;
            transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease, background-color .18s ease;
        }

        body.dashboard-modern .reportes-distribution-link:hover,
        body.dashboard-modern .reportes-distribution-link:focus-visible {
            transform: translateY(-1px);
            border-color: rgba(37, 99, 235, .22);
            background: #f8fbff;
            box-shadow: inset 0 0 0 1px rgba(37, 99, 235, .10);
            outline: none;
        }

        body.dashboard-modern .reportes-distribution-swatch {
            width: 14px;
            height: 14px;
            border-radius: 999px;
            background: var(--swatch-color, #cbd5e1);
            box-shadow: 0 0 0 4px color-mix(in srgb, var(--swatch-color, #cbd5e1) 18%, #ffffff);
            flex-shrink: 0;
        }

        body.dashboard-modern .reportes-distribution-copy {
            min-width: 0;
        }

        body.dashboard-modern .reportes-distribution-copy strong,
        body.dashboard-modern .reportes-distribution-copy small {
            display: block;
        }

        body.dashboard-modern .reportes-distribution-copy strong {
            color: #0f172a;
            font-size: .98rem;
            font-weight: 700;
        }

        body.dashboard-modern .reportes-distribution-copy small {
            margin-top: 4px;
            color: #64748b;
            line-height: 1.45;
        }

        body.dashboard-modern .reportes-distribution-value {
            color: #0f172a;
            font-size: 1.15rem;
            font-weight: 800;
            white-space: nowrap;
        }

        body.dashboard-modern .reportes-activity-table td {
            vertical-align: middle;
        }

        body.dashboard-modern .reportes-activity-date {
            white-space: nowrap;
            font-weight: 700;
            color: #0f172a;
        }

        body.dashboard-modern .reportes-activity-name,
        body.dashboard-modern .reportes-activity-area {
            font-weight: 600;
        }

        body.dashboard-modern .reportes-activity-empty {
            padding: 16px 0 6px;
        }

        body.dashboard-modern .reportes-activity-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 100px;
        }

        @media (max-width: 1200px) {
            body.dashboard-modern .reportes-metrics {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            body.dashboard-modern .reportes-distribution-layout {
                grid-template-columns: minmax(0, 1fr);
            }

            body.dashboard-modern .reportes-metric:nth-child(3n) {
                border-right: 1px solid #e2e8f0;
            }

            body.dashboard-modern .reportes-metric:nth-child(2n) {
                border-right: 0;
            }

            body.dashboard-modern .reportes-metric:nth-last-child(-n+2) {
                border-bottom: 0;
            }
        }

        @media (max-width: 760px) {
            body.dashboard-modern .reportes-filter-wrap .panel-filter-grid { grid-template-columns: 1fr !important; }
            body.dashboard-modern .reportes-filter-wrap .panel-filter-grid,
            body.dashboard-modern .reportes-metrics {
                grid-template-columns: 1fr;
            }

            body.dashboard-modern .reportes-filter-wrap .panel-filter-actions {
                justify-content: stretch;
            }

            body.dashboard-modern .reportes-module-actions {
                width: 100%;
            }

            body.dashboard-modern .reportes-metric {
                border-right: 0;
            }

            body.dashboard-modern .reportes-metric:not(:last-child) {
                border-bottom: 1px solid #e2e8f0;
            }

            body.dashboard-modern .reportes-distribution-link {
                grid-template-columns: auto minmax(0, 1fr);
            }

            body.dashboard-modern .reportes-distribution-value {
                grid-column: 2;
                justify-self: start;
            }
        }
    </style>
