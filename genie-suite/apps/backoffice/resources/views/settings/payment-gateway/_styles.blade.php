{{-- Self-contained styles for the Payment Gateway pages (no dependency on the CSS build). --}}
<style>
    .pg { width: 100%; color: #0F172A; }
    @media (min-width: 1280px) {
        .pg-split .pg-fields { margin-top: 0; padding-top: 0; border-top: 0; }
        .pg-modes { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    .pg-intro { margin: 0 0 1.25rem; font-size: .875rem; color: #64748B; }
    .pg-card { border: 1px solid #E2E8F0; border-radius: 1rem; background: #fff; box-shadow: 0 1px 2px rgba(15,23,42,.05); padding: 1.5rem; }
    .pg-card + .pg-card { margin-top: 1.5rem; }
    .pg-card-h { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; margin-bottom: 1.25rem; }
    .pg-card-h h2 { margin: 0; font-size: 1rem; font-weight: 600; }
    .pg-card-h p { margin: .25rem 0 0; font-size: .8125rem; color: #64748B; }
    .pg-badge { flex: none; border-radius: 999px; padding: .25rem .75rem; font-size: .75rem; font-weight: 600; white-space: nowrap; }
    .pg-badge.ok { background: #ECFDF5; color: #047857; }
    .pg-badge.warn { background: #FFFBEB; color: #B45309; }
    .pg-badge.muted { background: #F1F5F9; color: #475569; }
    .pg-label { display: block; margin: 0 0 .5rem; font-size: .8125rem; font-weight: 600; color: #334155; }
    .pg-providers { display: grid; grid-template-columns: repeat(auto-fill, minmax(11rem, 1fr)); gap: .625rem; }
    .pg-prov { position: relative; display: block; padding: .75rem .875rem; border: 1.5px solid #E2E8F0; border-radius: .75rem; cursor: pointer; transition: border-color .12s, background .12s; }
    .pg-prov input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .pg-prov strong { display: block; font-size: .875rem; font-weight: 600; }
    .pg-prov span { display: block; margin-top: .125rem; font-size: .6875rem; line-height: 1.35; color: #64748B; }
    .pg-prov:hover { border-color: #CBD5E1; }
    .pg-prov:has(input:checked) { border-color: #4F46E5; background: #EEF2FF; }
    .pg-prov:has(input:focus-visible) { outline: 2px solid #6366F1; outline-offset: 2px; }
    .pg-env { display: inline-flex; padding: .25rem; border-radius: .75rem; background: #F1F5F9; }
    .pg-env label { position: relative; padding: .375rem .875rem; border-radius: .5rem; font-size: .8125rem; font-weight: 600; color: #475569; cursor: pointer; }
    .pg-env input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .pg-env label:has(input:checked) { background: #fff; color: #0F172A; box-shadow: 0 1px 2px rgba(15,23,42,.12); }
    .pg-env label:has(input:focus-visible) { outline: 2px solid #6366F1; }
    .pg-env-note { margin: .5rem 0 0; font-size: .75rem; color: #64748B; }
    .pg-env-note.live { color: #B45309; }
    .pg-row { margin-top: 1.5rem; }
    .pg-fields { display: grid; gap: 1rem; margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid #F1F5F9; }
    .pg-fields[hidden] { display: none; }
    .pg-where { margin: 0; padding: .625rem .875rem; border-radius: .625rem; background: #F8FAFC; font-size: .75rem; color: #475569; }
    .pg-field label { display: flex; align-items: baseline; justify-content: space-between; gap: .75rem; margin-bottom: .375rem; font-size: .8125rem; font-weight: 600; color: #334155; }
    .pg-field label small { font-weight: 500; color: #059669; }
    .pg-field input, .pg-field textarea { width: 100%; box-sizing: border-box; border: 1px solid #CBD5E1; border-radius: .625rem; padding: .5625rem .75rem;
                                          font: inherit; font-size: .875rem; color: #0F172A; background: #fff; outline: none; }
    .pg-field textarea { min-height: 7.5rem; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: .75rem; resize: vertical; }
    .pg-field input:focus, .pg-field textarea:focus { border-color: #6366F1; box-shadow: 0 0 0 3px rgba(99,102,241,.15); }
    .pg-field p { margin: .375rem 0 0; font-size: .75rem; color: #64748B; }
    .pg-field .pg-req { color: #DC2626; }
    .pg-field.has-error input, .pg-field.has-error textarea { border-color: #F87171; }
    .pg-field .pg-ferr { color: #B91C1C; }
    .pg-actions { display: flex; align-items: center; justify-content: flex-end; gap: .75rem; margin-top: 1.5rem; }
    .pg-btn { display: inline-flex; align-items: center; border: 0; border-radius: .75rem; padding: .625rem 1.25rem; background: #4F46E5; color: #fff;
              font: inherit; font-size: .875rem; font-weight: 600; cursor: pointer; text-decoration: none; }
    .pg-btn:hover { background: #4338CA; }
    .pg-btn:disabled { opacity: .5; cursor: not-allowed; }
    .pg-btn.ghost { background: #fff; color: #334155; border: 1px solid #E2E8F0; }
    .pg-alert { margin-bottom: 1.25rem; border-radius: .75rem; padding: .75rem 1rem; font-size: .875rem; }
    .pg-alert.err { border: 1px solid #FECACA; background: #FEF2F2; color: #991B1B; }
    .pg-alert.warn { border: 1px solid #FDE68A; background: #FFFBEB; color: #92400E; }
    .pg-alert code { font-size: .75rem; }
    .pg-alert ul { margin: 0; padding-left: 1.125rem; }
    .pg-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .pg-table th { padding: 0 .75rem .625rem; text-align: left; font-size: .75rem; font-weight: 600; color: #64748B; border-bottom: 1px solid #E2E8F0; }
    .pg-table td { padding: .75rem; border-bottom: 1px solid #F1F5F9; vertical-align: middle; }
    .pg-table tr:last-child td { border-bottom: 0; }
    .pg-table td small { display: block; font-size: .75rem; color: #94A3B8; }
    .pg-table a.pg-link { font-weight: 600; color: #4F46E5; text-decoration: none; }
    .pg-modes { display: grid; gap: .75rem; }
    .pg-mode { display: flex; gap: .75rem; padding: 1rem; border: 1.5px solid #E2E8F0; border-radius: .875rem; cursor: pointer; }
    .pg-mode:has(input:checked) { border-color: #4F46E5; background: #EEF2FF; }
    .pg-mode input { margin-top: .1875rem; accent-color: #4F46E5; }
    .pg-mode strong { display: block; font-size: .875rem; }
    .pg-mode span { display: block; margin-top: .125rem; font-size: .75rem; color: #64748B; }
    .pg-back { display: inline-flex; align-items: center; gap: .375rem; margin-bottom: 1rem; font-size: .8125rem; font-weight: 600; color: #4F46E5; text-decoration: none; }
    .pg-empty { margin: 0; font-size: .875rem; color: #64748B; }
    @media (max-width: 640px) { .pg-table .pg-hide-sm { display: none; } }
</style>
