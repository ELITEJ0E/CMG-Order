<?php

namespace App\Home\Http;

use App\Home\RecentRecords;
use App\Home\RecordType;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Notes, for Home's Jump Back In, that the person opened a record's page (`RecordOpening::class.':campaign'`): once the
 * page has opened, so a record the person may not see, or one not found, is not noted. Its slide-in counts as well,
 * as the prototype's does (it is the same page in a frame). The route's parameter is named as the record type.
 */
final readonly class RecordOpening
{
    public function __construct(private RecentRecords $records) {}

    public function handle(Request $request, Closure $next, string $type): Response
    {
        $response = $next($request);
        $record = $request->route(RecordType::from($type)->value);

        if ($response->isSuccessful() && $request->isMethod('GET') && $record instanceof Model && $request->user() !== null) {
            $this->records->opened($request->user()->getAuthIdentifier(), RecordType::from($type), (int) $record->getKey());
        }

        return $response;
    }
}
