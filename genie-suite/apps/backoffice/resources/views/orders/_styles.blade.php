{{-- Self-contained styles for the Orders pages (no dependency on the CSS build), on Payment Gateway's card, badge and table look. --}}
<style>
    .od { width: 100%; color: #0F172A; }
    .od-intro { margin: 0 0 1.25rem; font-size: .875rem; color: #64748B; }
    .od-card { border: 1px solid #E2E8F0; border-radius: 1rem; background: #fff; box-shadow: 0 1px 2px rgba(15,23,42,.05); padding: 1.5rem; }
    .od-card.flush { padding: 0; overflow: hidden; }
    .od-card-h { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; margin-bottom: 1.25rem; }
    .od-card-h h2 { margin: 0; font-size: 1rem; font-weight: 600; }
    .od-card-h p { margin: .25rem 0 0; font-size: .8125rem; color: #64748B; }
    .od-badge { display: inline-block; flex: none; border-radius: 999px; padding: .25rem .75rem; font-size: .75rem; font-weight: 600; white-space: nowrap; }
    .od-badge.ok { background: #ECFDF5; color: #047857; }
    .od-badge.warn { background: #FFFBEB; color: #B45309; }
    .od-badge.info { background: #EFF6FF; color: #1D4ED8; }
    .od-badge.bad { background: #FEF2F2; color: #B91C1C; }
    .od-badge.muted { background: #F1F5F9; color: #475569; }

    /* Filters */
    .od-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: .75rem; margin-bottom: 1.25rem; }
    .od-field { display: grid; gap: .375rem; }
    .od-field label { font-size: .75rem; font-weight: 600; color: #475569; }
    .od-field input, .od-field select { box-sizing: border-box; height: 2.5rem; border: 1px solid #CBD5E1; border-radius: .625rem; padding: 0 .75rem;
                                        font: inherit; font-size: .875rem; color: #0F172A; background: #fff; outline: none; }
    .od-field input:focus, .od-field select:focus { border-color: #6366F1; box-shadow: 0 0 0 3px rgba(99,102,241,.15); }
    .od-field.num input { width: 7rem; }
    .od-btn { display: inline-flex; align-items: center; justify-content: center; height: 2.5rem; border: 0; border-radius: .75rem; padding: 0 1.25rem;
              background: #4F46E5; color: #fff; font: inherit; font-size: .875rem; font-weight: 600; cursor: pointer; text-decoration: none; }
    .od-btn:hover { background: #4338CA; }
    .od-btn.ghost { background: #fff; color: #334155; border: 1px solid #E2E8F0; }
    .od-btn.ghost:hover { background: #F8FAFC; }
    .od-btn.danger { background: #DC2626; }
    .od-btn.danger:hover { background: #B91C1C; }
    .od-btn.sm { height: 1.875rem; padding: 0 .625rem; border-radius: .5rem; font-size: .75rem; }

    /* Tables */
    .od-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .od-table th { padding: .75rem 1rem; text-align: left; font-size: .75rem; font-weight: 600; letter-spacing: .025em; text-transform: uppercase;
                   color: #64748B; background: #F8FAFC; border-bottom: 1px solid #E2E8F0; white-space: nowrap; }
    .od-table td { padding: .875rem 1rem; border-bottom: 1px solid #F1F5F9; vertical-align: middle; }
    .od-table tr:last-child td { border-bottom: 0; }
    .od-table td small { display: block; font-size: .75rem; color: #94A3B8; }
    .od-table .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .od-table tbody tr.od-row { cursor: pointer; }
    .od-table tbody tr.od-row:hover td { background: #F8FAFC; }
    .od-table a.od-link { font-weight: 600; color: #4F46E5; text-decoration: none; }
    .od-table a.od-link:hover { text-decoration: underline; }
    .od-scroll { overflow-x: auto; }
    .od-empty { margin: 0; padding: 2.5rem 1.5rem; text-align: center; font-size: .875rem; color: #64748B; }
    .od-pager { display: flex; justify-content: flex-end; gap: .5rem; margin-top: 1rem; }
    .od-pager span.od-btn { opacity: .45; cursor: default; }

    /* An order */
    .od-back { display: inline-flex; align-items: center; gap: .375rem; margin-bottom: 1rem; font-size: .8125rem; font-weight: 600; color: #4F46E5; text-decoration: none; }
    .od-head { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; margin-bottom: .375rem; }
    .od-head h2 { margin: 0; font-size: 1.5rem; font-weight: 700; letter-spacing: -.01em; }
    .od-times { margin: 0 0 1.5rem; font-size: .8125rem; color: #64748B; }
    .od-dl { display: grid; grid-template-columns: minmax(7rem, auto) 1fr; gap: .75rem 1rem; margin: 0; font-size: .875rem; }
    .od-dl dt { color: #64748B; }
    .od-dl dd { margin: 0; min-width: 0; overflow-wrap: anywhere; }
    .od-dl dd small { display: block; font-size: .75rem; color: #94A3B8; }
    .od-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: .75rem; color: #475569; }
    .od-copy { display: inline-flex; align-items: center; gap: .5rem; }
    .od-totals { margin: 0; padding: 1rem; border-top: 1px solid #E2E8F0; display: grid; grid-template-columns: 1fr auto; gap: .5rem 1.5rem; font-size: .875rem; }
    .od-totals dt { color: #64748B; text-align: right; }
    .od-totals dt small { display: block; font-size: .75rem; color: #94A3B8; }
    .od-totals dd { margin: 0; text-align: right; font-variant-numeric: tabular-nums; }
    .od-totals .od-total { padding-top: .5rem; border-top: 1px solid #F1F5F9; font-size: 1rem; font-weight: 700; color: #0F172A; }
    .od-totals .od-off { color: #047857; }
    .od-events { list-style: none; margin: 0; padding: 0; display: grid; gap: .875rem; }
    .od-events li { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; font-size: .875rem; }
    .od-events strong { display: block; font-weight: 600; }
    .od-events span.od-note { display: block; margin-top: .125rem; font-size: .8125rem; color: #64748B; }
    .od-none { margin: 0; font-size: .875rem; color: #64748B; }

    /* Staff's actions on an order */
    .od-closed { margin: -.75rem 0 1.5rem; border-radius: .75rem; padding: .75rem 1rem; background: #F8FAFC; border: 1px solid #E2E8F0; font-size: .875rem; color: #334155; }
    .od-closed strong { font-weight: 600; color: #0F172A; }
    .od-alert { margin-bottom: 1.25rem; border-radius: .75rem; padding: .75rem 1rem; font-size: .875rem; }
    .od-alert.err { border: 1px solid #FECACA; background: #FEF2F2; color: #991B1B; }
    .od-form { display: grid; gap: 1rem; }
    .od-field.wide input { width: 100%; }
    .od-field.has-error input { border-color: #F87171; }
    .od-ferr { margin: 0; font-size: .75rem; color: #B91C1C; }
    .od-field .od-ferr { margin-top: -.125rem; }
    .od-confirm { display: grid; gap: .375rem; }
    .od-check { display: flex; align-items: flex-start; gap: .625rem; font-size: .875rem; color: #334155; cursor: pointer; }
    .od-check input { flex: none; width: 1rem; height: 1rem; margin: .125rem 0 0; accent-color: #DC2626; }
    .od-check.has-error span { color: #B91C1C; }
    .od-form-actions { display: flex; justify-content: flex-end; }

    /* Refunds */
    .od-totals .od-kept { font-weight: 700; color: #0F172A; }
    .od-card-h p.od-left { margin-top: .625rem; font-size: .875rem; color: #0F172A; }
    .od-refund { position: relative; }
    .od-mode-radio { position: absolute; top: 0; left: 0; width: 1px; height: 1px; margin: 0; opacity: 0; pointer-events: none; }
    .od-modes { display: inline-flex; justify-self: start; gap: .25rem; padding: .25rem; border-radius: .75rem; background: #F1F5F9; }
    .od-modes label { padding: .375rem .875rem; border-radius: .5rem; font-size: .8125rem; font-weight: 600; color: #64748B; cursor: pointer; }
    #refund-mode-items:checked ~ .od-modes label[for="refund-mode-items"],
    #refund-mode-amount:checked ~ .od-modes label[for="refund-mode-amount"] { background: #fff; color: #0F172A; box-shadow: 0 1px 2px rgba(15,23,42,.1); }
    #refund-mode-items:focus-visible ~ .od-modes label[for="refund-mode-items"],
    #refund-mode-amount:focus-visible ~ .od-modes label[for="refund-mode-amount"] { outline: 2px solid #6366F1; outline-offset: 1px; }
    #refund-mode-items:checked ~ .od-panel-amount,
    #refund-mode-amount:checked ~ .od-panel-items { display: none; }
    .od-panel { display: grid; gap: .75rem; }
    .od-boxed { border: 1px solid #E2E8F0; border-radius: .75rem; }
    .od-refund-lines td, .od-refund-lines th { padding-left: .75rem; padding-right: .75rem; }
    .od-refund-lines input { box-sizing: border-box; width: 4.25rem; height: 2.25rem; border: 1px solid #CBD5E1; border-radius: .5rem; padding: 0 .5rem;
                             font: inherit; font-size: .875rem; text-align: right; color: #0F172A; background: #fff; outline: none; }
    .od-refund-lines input:focus { border-color: #6366F1; box-shadow: 0 0 0 3px rgba(99,102,241,.15); }
    .od-refund-lines input:disabled { background: #F8FAFC; color: #94A3B8; }
    .od-refund-lines tr.has-error input { border-color: #F87171; }
    .od-refund-lines td small.od-ferr { color: #B91C1C; }
    .od-refund-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; font-size: .875rem; color: #475569; }
    .od-refund-foot strong { color: #0F172A; font-variant-numeric: tabular-nums; }
    .od-refund-foot .od-btn[hidden] { display: none; }
    .od-field input.od-rm { width: 10rem; }
    .od-help { margin: 0; font-size: .75rem; color: #64748B; }
    .od-refunds { list-style: none; margin: 0; padding: 0; display: grid; gap: 1rem; font-size: .875rem; }
    .od-refunds li { display: grid; gap: .25rem; padding-bottom: 1rem; border-bottom: 1px solid #F1F5F9; }
    .od-refunds li:last-child { padding-bottom: 0; border-bottom: 0; }
    .od-refunds-h { display: flex; align-items: baseline; justify-content: space-between; gap: 1rem; }
    .od-refunds-h strong { font-weight: 600; font-variant-numeric: tabular-nums; }
    .od-refunds .od-note { font-size: .8125rem; color: #64748B; }
    @media (max-width: 1023px) { .od-table .od-hide-md { display: none; } }
    @media (max-width: 640px) { .od-table .od-hide-sm { display: none; } }
</style>
