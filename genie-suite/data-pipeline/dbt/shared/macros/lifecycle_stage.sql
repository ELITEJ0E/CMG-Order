{#
  The CDP's Lifecycle Stage rule. The CDP's cdp_member_profile and
  cdp_member_stage_spans (which cdp_member_stages merges) use it, and so does
  the Dashboard's mart_member_stages, in its own bands.
#}

{#
  The gap a Member's Lifecycle Stage is judged against (slice 8, D3; slice 10,
  D3): their Usual Gap held between 7 and 45 days, or a fixed 14 days while it
  is not known (one day visited).
#}
{% macro cdp_stage_gap_days(usual_gap_days) -%}
    (case
        when {{ usual_gap_days }} is null then 14
        else least(greatest({{ usual_gap_days }}, 7), 45)
    end)
{%- endmacro %}

{#
  The most days quiet a Member stays in `stage` (active, lapsing or at_risk):
  up to 2x the stage gap Active, 3x Lapsing, 4x At risk, then Dormant, and
  Dormant after 180 days whatever the gap. The profile's stage today and the
  stage history's past stages both come from it (CDP slice 12, D6).
#}
{% macro cdp_stage_last_day(stage, stage_gap_days) -%}
    {%- set multiples = {'active': 2, 'lapsing': 3, 'at_risk': 4} -%}
    least(floor({{ multiples[stage] }} * {{ stage_gap_days }})::integer, 180)
{%- endmacro %}

{#
  A Member's Lifecycle Stage after `days_quiet` days without a Visit; null days
  quiet is a Member who never visited.
#}
{% macro cdp_lifecycle_stage(days_quiet, stage_gap_days) -%}
    (case
        when {{ days_quiet }} is null then 'never_visited'
        when {{ days_quiet }} > {{ shared.cdp_stage_last_day('at_risk', stage_gap_days) }} then 'dormant'
        when {{ days_quiet }} > {{ shared.cdp_stage_last_day('lapsing', stage_gap_days) }} then 'at_risk'
        when {{ days_quiet }} > {{ shared.cdp_stage_last_day('active', stage_gap_days) }} then 'lapsing'
        else 'active'
    end)
{%- endmacro %}
