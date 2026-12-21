{% macro normalize_malaysian_phone(phone_expression) %}
    case
        when nullif(regexp_replace({{ phone_expression }}, '[^0-9]', '', 'g'), '') is null then null
        when regexp_replace({{ phone_expression }}, '[^0-9]', '', 'g') ~ '^0' then
            '60' || substring(regexp_replace({{ phone_expression }}, '[^0-9]', '', 'g') from 2)
        when regexp_replace({{ phone_expression }}, '[^0-9]', '', 'g') ~ '^60' then
            regexp_replace({{ phone_expression }}, '[^0-9]', '', 'g')
        else regexp_replace({{ phone_expression }}, '[^0-9]', '', 'g')
    end
{% endmacro %}
