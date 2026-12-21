{{-- Shared styles for Payment Channels (business + store pages). Self-contained. --}}
    <style>
        /* Self-contained so it doesn't depend on the CSS build. */
        .pc { width: 100%; }
        @media (min-width: 1280px) {
            .pc-card { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .pc-group + .pc-group { border-top: 0; }
            .pc-group:nth-child(n+3) { border-top: 1px solid #E2E8F0; }
            .pc-group:nth-child(odd) { border-right: 1px solid #E2E8F0; }
        }
        .pc-intro { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; margin-bottom: 1.5rem; }
        .pc-intro p { margin: 0; font-size: .875rem; color: #64748B; }
        .pc-count { flex: none; border-radius: 999px; padding: .25rem .75rem; font-size: .75rem; font-weight: 600; background: #ECFDF5; color: #047857; }
        .pc-card { border: 1px solid #E2E8F0; border-radius: 1rem; background: #fff; box-shadow: 0 1px 2px rgba(15,23,42,.05); overflow: hidden; }
        .pc-group + .pc-group { border-top: 1px solid #E2E8F0; }
        .pc-group h3 { margin: 0; padding: .875rem 1.25rem .25rem; font-size: .75rem; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: #64748B; }
        .pc-row { display: flex; align-items: center; gap: .875rem; padding: .75rem 1.25rem; }
        .pc-row:last-child { padding-bottom: 1rem; }
        .pc-icon { flex: none; display: inline-flex; align-items: center; justify-content: center; width: 2.5rem; height: 2.5rem; border-radius: .625rem; background: #F1F5F9; color: #334155; }
        .pc-icon svg { width: 1.25rem; height: 1.25rem; }
        .pc-text { flex: 1; min-width: 0; }
        .pc-text strong { display: block; font-size: .875rem; font-weight: 600; color: #0F172A; }
        .pc-text span { display: block; margin-top: .125rem; font-size: .75rem; color: #64748B; }
        .pc-row.is-off .pc-icon, .pc-row.is-off .pc-text { opacity: .5; }
        .pc-switch { display: inline-flex; align-items: center; gap: .625rem; cursor: pointer; user-select: none; flex: none; }
        .pc-switch input[type="checkbox"] { position: absolute; opacity: 0; width: 1px; height: 1px; }
        .pc-switch-track { position: relative; flex: none; width: 2.75rem; height: 1.5rem; border-radius: 999px; background: #CBD5E1; transition: background .15s; }
        .pc-switch-thumb { position: absolute; top: .1875rem; left: .1875rem; width: 1.125rem; height: 1.125rem; border-radius: 999px; background: #fff;
                           box-shadow: 0 1px 2px rgba(0,0,0,.25); transition: transform .15s; }
        .pc-switch input:checked + .pc-switch-track { background: #4F46E5; }
        .pc-switch input:checked + .pc-switch-track .pc-switch-thumb { transform: translateX(1.25rem); }
        .pc-switch input:focus-visible + .pc-switch-track { outline: 2px solid #6366F1; outline-offset: 2px; }
        .pc-switch small { width: 1.5rem; font-size: .75rem; font-weight: 600; color: #475569; }
        .pc-note { margin: 1rem 0 0; font-size: .75rem; color: #64748B; }
        .pc-actions { display: flex; align-items: center; justify-content: flex-end; gap: .75rem; margin-top: 1.5rem; }
        .pc-save { border: 0; border-radius: .75rem; padding: .625rem 1.25rem; background: #4F46E5; color: #fff; font: inherit; font-size: .875rem; font-weight: 600; cursor: pointer; }
        .pc-save:hover { background: #4338CA; }
        .pc-err { margin-bottom: 1.5rem; border: 1px solid #FECACA; border-radius: .75rem; background: #FEF2F2; padding: .75rem 1rem; font-size: .875rem; color: #991B1B; }
        .pc-live-err { margin: 0; font-size: .75rem; color: #B91C1C; }
        .pc-stores { margin-top: 1.5rem; display: block !important; padding: 1.25rem; }
        .pc-stores-h h3 { margin: 0; font-size: 1rem; font-weight: 600; color: #0F172A; }
        .pc-stores-h p { margin: .25rem 0 1rem; font-size: .8125rem; color: #64748B; }
        .pc-stores-empty { margin: 0; font-size: .875rem; color: #64748B; }
        .pc-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .pc-table th { padding: 0 .75rem .625rem; text-align: left; font-size: .75rem; font-weight: 600; color: #64748B; border-bottom: 1px solid #E2E8F0; }
        .pc-table td { padding: .75rem; border-bottom: 1px solid #F1F5F9; vertical-align: middle; color: #0F172A; }
        .pc-table tr:last-child td { border-bottom: 0; }
        .pc-table td small { display: block; font-size: .75rem; color: #94A3B8; }
        .pc-tag { display: inline-block; border-radius: 999px; padding: .1875rem .625rem; font-size: .75rem; font-weight: 600; background: #ECFDF5; color: #047857; }
        .pc-tag.part { background: #EEF2FF; color: #4338CA; }
        .pc-tag.warn { background: #FFFBEB; color: #B45309; }
        .pc-link { font-weight: 600; color: #4F46E5; text-decoration: none; }
        .pc-back { display: inline-flex; align-items: center; gap: .375rem; margin-bottom: 1rem; font-size: .8125rem; font-weight: 600; color: #4F46E5; text-decoration: none; }
        .pc-offlist { margin: 1rem 0 0; font-size: .75rem; color: #64748B; }
    </style>
