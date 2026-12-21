{#
  The first Demo Tenant ID. A Demo Tenant (demo-tenants.yaml at the repo root;
  docs/plans/tenant-generator) is one found in a project's raw data with
  tenant_id >= this: no list, no seed, so a warehouse without one (Hungry
  House's alone, silo_mk, a reset Demo) has none and the Demo data tests
  (tests/demo/ in each project) pass there.

  The default is held here, as business_timezone() holds its own: a var set in
  this package would never reach the projects. `--vars '{first_demo_tenant_id:
  ...}'` overrides it for one invocation. The same number is the runner's
  FIRST_DEMO_TENANT_ID (data-pipeline/runner/work.py), the check on
  pipeline.runs (runner/migrations/0003_reset_tenant.sql) and the Demo Tenant
  Registry's FIRST_TENANT_ID (tools/tenant-generator/core/src/Registry/
  Registry.php); tests/test_demo_data_tests.py holds this to the runner's.
#}
{% macro first_demo_tenant_id() -%}
    {{- var('first_demo_tenant_id', 9001) -}}
{%- endmacro %}
