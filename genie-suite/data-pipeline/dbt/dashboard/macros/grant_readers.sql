{#
  Applies each built model's `grants:` config (dbt_project.yml) to its
  relation as it stands, without building it: what a build would grant and
  revoke, now. For tables built before a reader's grant was configured, such as
  every table when the readers were first added (infra/staging/README.md):

      dbt run-operation grant_readers

  Run it as the transform login (dashboard_transform), which owns the
  relations: dbt revokes only the grants their owner made. A build applies the
  same grants anyway, so after one this changes nothing.
#}
{% macro grant_readers() %}
    {%- set applied = [] -%}
    {%- for node in graph.nodes.values()
        if node.resource_type == 'model' and node.package_name == project_name and node.config.grants -%}
        {%- set relation = adapter.get_relation(database=node.database, schema=node.schema, identifier=node.alias) -%}
        {%- if relation is not none -%}
            {%- do apply_grants(relation, node.config.grants, should_revoke=True) -%}
            {%- do applied.append(relation) -%}
        {%- endif -%}
    {%- endfor -%}
    {{ log('grant_readers: applied the grants of ' ~ applied | length ~ ' relations', info=True) }}
{% endmacro %}
