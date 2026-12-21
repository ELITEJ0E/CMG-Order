-- One row: the date the CDP marts are built as of, and when they were built. The CDP's Segment builder shows it, and
-- slice 8c evaluates Segments when it moves.
select
    {{ shared.cdp_as_of_date() }}::date as as_of_date,
    current_timestamp::timestamptz as built_at
