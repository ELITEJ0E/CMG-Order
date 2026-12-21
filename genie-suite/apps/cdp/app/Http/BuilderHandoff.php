<?php

namespace App\Http;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A Segment or a Voucher built in a new tab from a Campaign or an Automation builder (CDP prototype v1.1
 * `builder-frame.js` `BFRAME.handoff`, W8). Build a segment and New Voucher name the builder that opened them
 * (`?from=campaign&field=seg&tab=<id>`), and the Segment or Voucher builder posts the same with its save. The save then
 * comes back to that builder's own address with the record made (`&made=<id>`), which shows the done card ("Segment X
 * Saved", View Segment, Close Tab) in place of moving on; the done card hands the record back to the opening tab
 * (`resources/js/handoff.ts`). The record is in the address, not the session, so no other request can take it first. A
 * save without the hand-off, or with one that is not well formed, goes on as before.
 */
final class BuilderHandoff
{
    /** The builders that open another one, and the field each picks the record in. */
    private const FROM = ['campaign', 'automation'];

    private const FIELDS = ['seg', 'voucher'];

    /**
     * The opening builder, as a save posts it (`handoff`) or the address names it, or null when there is none.
     *
     * @return array{from: string, field: string, tab: string}|null
     */
    public static function of(mixed $values): ?array
    {
        if (! is_array($values)) {
            return null;
        }

        $from = $values['from'] ?? null;
        $field = $values['field'] ?? null;
        $tab = $values['tab'] ?? null;

        if (! in_array($from, self::FROM, true) || ! in_array($field, self::FIELDS, true) || ! is_string($tab) || preg_match('/^[A-Za-z0-9]{1,40}$/', $tab) !== 1) {
            return null;
        }

        return ['from' => $from, 'field' => $field, 'tab' => $tab];
    }

    /**
     * After a save opened from another builder: back to the builder's own address, as it was opened, naming the record
     * made. Null when the save was not opened that way.
     */
    public static function made(Request $request, string $route, int $id): ?RedirectResponse
    {
        $handoff = self::of($request->input('handoff'));

        return $handoff === null ? null : to_route($route, [...$handoff, 'made' => $id]);
    }

    /**
     * The done card, when the address names the opening builder and a record made: null otherwise, or when the Tenant
     * has no such record, so the builder opens.
     *
     * @param  'segment'|'voucher'  $kind
     * @param  Closure(int): (array{name: string}|null)  $find  the record's name
     */
    public static function done(Request $request, string $kind, Closure $find): ?Response
    {
        $handoff = self::of($request->query());
        $id = $request->query('made');

        if ($handoff === null || ! is_string($id) || ! ctype_digit($id)) {
            return null;
        }

        $made = $find((int) $id);

        return $made === null ? null : Inertia::render('Handoff/Done', ['made' => ['kind' => $kind, 'id' => (int) $id, ...$made, ...$handoff]]);
    }
}
