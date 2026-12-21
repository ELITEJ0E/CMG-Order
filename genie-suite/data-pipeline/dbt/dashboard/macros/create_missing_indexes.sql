{#
  Creates each built model's configured `indexes=` that its table lacks, without building it. dbt makes an incremental
  model's indexes only when it creates the table (a first build or --full-refresh), so a table built before an index
  was configured never gets it from a build:

      dbt run-operation create_missing_indexes                 # create them
      dbt run-operation create_missing_indexes --args '{dry_run: true}'   # list them only

  An index counts as present when the table has one on the same columns, in order, with the same uniqueness, whatever
  its name. Each is created and committed on its own, so a failure keeps the ones before it. `create index` blocks
  writes to its table while it builds (reads go on), so run it outside a batch build or Sync. Run it as the transform
  login (dashboard_transform), which owns the tables: only a table's owner may index it.
#}
{% macro create_missing_indexes(dry_run=false) %}
    {%- if not execute -%}{{ return(none) }}{%- endif -%}
    {%- set created = [] -%}
    {%- for node in graph.nodes.values()
        if node.resource_type == 'model' and node.package_name == project_name
        and node.config.materialized in ('table', 'incremental') and node.config.get('indexes') -%}
        {%- set relation = adapter.get_relation(database=node.database, schema=node.schema, identifier=node.alias) -%}
        {%- if relation is not none -%}
            {%- set existing = run_query(existing_index_columns_sql(relation)) -%}
            {%- set present = [] -%}
            {%- for row in existing.rows -%}
                {%- do present.append((row['columns'], row['is_unique'])) -%}
            {%- endfor -%}
            {%- for index in node.config.get('indexes') -%}
                {%- set wanted = (index['columns'] | join(','), index.get('unique', false)) -%}
                {%- if wanted not in present -%}
                    {%- set sql = get_create_index_sql(relation, index) -%}
                    {{ log(('would create: ' if dry_run else 'creating: ') ~ (sql | trim | replace('\n', ' ')), info=True) }}
                    {%- if not dry_run -%}
                        {%- do run_query(sql) -%}
                        {%- do run_query('commit') -%}
                    {%- endif -%}
                    {%- do created.append(relation ~ ' ' ~ wanted[0]) -%}
                {%- endif -%}
            {%- endfor -%}
        {%- endif -%}
    {%- endfor -%}
    {{ log('create_missing_indexes: ' ~ ('would create ' if dry_run else 'created ') ~ created | length ~ ' indexes', info=True) }}
{% endmacro %}

{# Each index on the relation: its key columns in order, comma-separated (agate reads an array as text), and whether
   it is unique. #}
{% macro existing_index_columns_sql(relation) %}
    select
        string_agg(attribute.attname::text, ',' order by key.position) as columns,
        index.indisunique as is_unique
    from pg_index as index
    cross join lateral unnest(index.indkey) with ordinality as key(attnum, position)
    join pg_attribute as attribute
        on attribute.attrelid = index.indrelid and attribute.attnum = key.attnum
    where index.indrelid = '{{ relation }}'::regclass
    group by index.indexrelid, index.indisunique
{% endmacro %}
