<?php

namespace Tests\Support;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * LHDN's MyInvois faked over Http::fake (B14a), in the shape App\Einvoice\MyInvoisClient reads [LHDN: check: B14b
 * holds it to the sandbox and fixes it]: the identity service's token, submissions, a submission's state, a document's
 * details and the search by number; a cancel and a document's state (B14c). By default every document is accepted and
 * found valid at its first poll, every cancel succeeds and no buyer asks for a rejection. It keeps what was submitted,
 * so a test reads the documents and their hashes.
 */
final class FakeMyInvois
{
    public const URL = 'http://myinvois.test';

    public const PORTAL = 'https://preprod.myinvois.test';

    /** @var array<string, array{number: string, submission_uid: string, status: string, long_id: string|null}> by LHDN UUID */
    private array $documents = [];

    /** What a poll finds: `Valid`, `Invalid` or `Submitted` (still validating). */
    private string $outcome = 'Valid';

    /** @var list<array{code: string, target: string}> a document found invalid's errors */
    private array $invalidErrors = [];

    /** @var array<string, string> LHDN's error code by number, for documents refused in their submission */
    private array $refusals = [];

    /** @var array<string, string> LHDN's error code by number, for documents whose cancel it refuses */
    private array $cancelRefusals = [];

    /** @var array<string, string> by number: when its buyer asked for a rejection */
    private array $rejectionRequests = [];

    /** @var array<string, string> by number: when it was cancelled in LHDN's portal */
    private array $portalCancels = [];

    /** @var array<string, list<array{0: int, 1: array<string, mixed>, 2: array<string, string>}|'timeout'|'accept-timeout'>> answers queued per route */
    private array $queued = [];

    private int $tokens = 0;

    public static function install(): self
    {
        config([
            'myinvois.api_url' => self::URL,
            'myinvois.identity_url' => self::URL,
            'myinvois.portal_url' => self::PORTAL,
            'myinvois.client_id' => 'genie-intermediary',
            'myinvois.client_secret' => 'genie-secret',
            'myinvois.fake' => false,
        ]);

        $fake = new self;
        Http::fake(fn (Request $request) => $fake->answer($request));

        return $fake;
    }

    /** Polls find the documents still validating. */
    public function validating(): self
    {
        $this->outcome = 'Submitted';

        return $this;
    }

    /** Polls find the documents valid (the default). */
    public function valid(): self
    {
        $this->outcome = 'Valid';
        foreach ($this->documents as $uuid => $document) {
            if ($document['status'] === 'Submitted') {
                $this->documents[$uuid] = ['status' => 'Valid', 'long_id' => self::id(40)] + $document;
            }
        }

        return $this;
    }

    /**
     * Polls find the documents invalid, with these errors.
     *
     * @param  list<array{code: string, target: string}>  $errors
     */
    public function invalid(array $errors = [['code' => 'CF321', 'target' => 'Invoice.AccountingCustomerParty.Party.PartyIdentification.ID']]): self
    {
        $this->outcome = 'Invalid';
        $this->invalidErrors = $errors;

        return $this;
    }

    /** The submission refuses the document with the number at once. */
    public function refuse(string $number, string $code = 'CF404'): self
    {
        $this->refusals[$number] = $code;

        return $this;
    }

    /** LHDN refuses to cancel the document with the number: past the period, by default. */
    public function refuseCancel(string $number, string $code = 'OperationPeriodOver'): self
    {
        $this->cancelRefusals[$number] = $code;

        return $this;
    }

    /** The document's buyer asks LHDN for it to be rejected: its details say so. */
    public function rejectionRequested(string $number): self
    {
        $this->rejectionRequests[$number] = now()->utc()->format('Y-m-d\TH:i:s\Z');

        return $this;
    }

    /** The document is cancelled in LHDN's portal: its details say so. */
    public function cancelledInPortal(string $number): self
    {
        $this->portalCancels[$number] = now()->utc()->format('Y-m-d\TH:i:s\Z');

        return $this;
    }

    /**
     * The next call to the route (`token`, `submit`, `submission`, `details`, `search`, `cancel`) answers this.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    public function then(string $route, int $status, array $body = [], array $headers = []): self
    {
        $this->queued[$route][] = [$status, $body, $headers];

        return $this;
    }

    /** The next call to the route gets no answer: a timeout, the request unknown to LHDN. */
    public function timeout(string $route): self
    {
        $this->queued[$route][] = 'timeout';

        return $this;
    }

    /** The next submission is taken by LHDN, but its answer is lost (a timeout). */
    public function acceptThenTimeout(): self
    {
        $this->queued['submit'][] = 'accept-timeout';

        return $this;
    }

    public function tokens(): int
    {
        return $this->tokens;
    }

    /** @return list<Request> */
    public function calls(string $route = ''): array
    {
        return Http::recorded(fn (Request $request) => str_starts_with($request->url(), self::URL) && ($route === '' || self::route($request) === $route))
            ->map(fn (array $pair) => $pair[0])
            ->values()
            ->all();
    }

    /**
     * Every document submitted, in order: its number, hash, bytes and decoded JSON.
     *
     * @return list<array{number: string, hash: string, bytes: string, document: array<string, mixed>}>
     */
    public function submitted(): array
    {
        $documents = [];
        foreach ($this->calls('submit') as $request) {
            foreach ($request->data()['documents'] as $document) {
                $bytes = base64_decode($document['document'], true);
                $documents[] = [
                    'number' => $document['codeNumber'],
                    'hash' => $document['documentHash'],
                    'bytes' => $bytes,
                    'document' => json_decode($bytes, true, flags: JSON_THROW_ON_ERROR),
                ];
            }
        }

        return $documents;
    }

    /** The UUID LHDN gave the number. */
    public function uuidOf(string $number): ?string
    {
        foreach ($this->documents as $uuid => $document) {
            if ($document['number'] === $number) {
                return $uuid;
            }
        }

        return null;
    }

    private function answer(Request $request): ?PromiseInterface
    {
        if (! str_starts_with($request->url(), self::URL)) {
            return null;
        }

        $route = self::route($request);
        $queued = ($this->queued[$route] ?? []) === [] ? null : array_shift($this->queued[$route]);
        if ($queued === 'timeout') {
            throw new ConnectionException('cURL error 28: Operation timed out');
        }
        if ($queued === 'accept-timeout') {
            $this->submit($request);

            throw new ConnectionException('cURL error 28: Operation timed out');
        }
        if (is_array($queued)) {
            [$status, $body, $headers] = $queued;

            return Http::response($body === [] && $status >= 400 ? ['error' => ['code' => 'queued', 'message' => 'Queued answer']] : $body, $status, $headers);
        }

        return match ($route) {
            'token' => $this->token(),
            'submit' => Http::response($this->submit($request), 202),
            'submission' => $this->submission($request),
            'details' => $this->details($request),
            'search' => $this->search($request),
            'cancel' => $this->cancel($request),
            default => Http::response(['error' => ['code' => 'NotFound', 'message' => 'No such endpoint']], 404),
        };
    }

    private function token(): PromiseInterface
    {
        $this->tokens++;

        return Http::response(['access_token' => "myinvois-token-{$this->tokens}", 'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => 'InvoicingAPI']);
    }

    /** @return array<string, mixed> */
    private function submit(Request $request): array
    {
        $uid = self::id(26);
        $accepted = [];
        $rejected = [];
        foreach ($request->data()['documents'] as $document) {
            $number = $document['codeNumber'];
            if (isset($this->refusals[$number])) {
                $rejected[] = ['invoiceCodeNumber' => $number, 'error' => [
                    'code' => $this->refusals[$number],
                    'message' => 'Validation error',
                    'target' => $number,
                    'details' => [['code' => $this->refusals[$number], 'message' => 'Invalid value', 'target' => 'Invoice.IssueDate']],
                ]];

                continue;
            }
            $uuid = self::id(26);
            $this->documents[$uuid] = ['number' => $number, 'submission_uid' => $uid, 'status' => 'Submitted', 'long_id' => null];
            $accepted[] = ['uuid' => $uuid, 'invoiceCodeNumber' => $number];
        }

        return ['submissionUid' => $uid, 'acceptedDocuments' => $accepted, 'rejectedDocuments' => $rejected];
    }

    private function submission(Request $request): PromiseInterface
    {
        $uid = rawurldecode(Str::of(parse_url($request->url(), PHP_URL_PATH))->afterLast('/')->toString());
        $summary = [];
        foreach ($this->documents as $uuid => $document) {
            if ($document['submission_uid'] !== $uid) {
                continue;
            }
            if ($document['status'] === 'Submitted' && $this->outcome !== 'Submitted') {
                $document = ['status' => $this->outcome, 'long_id' => $this->outcome === 'Valid' ? self::id(40) : null] + $document;
                $this->documents[$uuid] = $document;
            }
            $summary[] = ['uuid' => $uuid, 'submissionUid' => $uid, 'longId' => $document['long_id'] ?? '', 'internalId' => $document['number'], 'status' => $document['status']];
        }

        $statuses = array_unique(array_column($summary, 'status'));

        return Http::response([
            'submissionUid' => $uid,
            'documentCount' => count($summary),
            'overallStatus' => in_array('Submitted', $statuses, true) ? 'InProgress' : (count($statuses) === 1 ? $statuses[0] : 'Partially Valid'),
            'documentSummary' => $summary,
        ]);
    }

    private function cancel(Request $request): PromiseInterface
    {
        $uuid = rawurldecode(Str::of(parse_url($request->url(), PHP_URL_PATH))->beforeLast('/state')->afterLast('/')->toString());
        $document = $this->documents[$uuid] ?? null;
        if ($document === null) {
            return Http::response(['error' => ['code' => 'NotFound', 'message' => 'No such document']], 404);
        }
        $refusal = $this->cancelRefusals[$document['number']] ?? ($document['status'] !== 'Valid' ? 'IncorrectState' : null);
        if ($refusal !== null) {
            return Http::response(['error' => ['code' => $refusal, 'message' => 'The document cannot be cancelled']], 400);
        }
        $this->documents[$uuid]['status'] = 'Cancelled';

        return Http::response(['uuid' => $uuid, 'status' => 'Cancelled']);
    }

    private function details(Request $request): PromiseInterface
    {
        $uuid = rawurldecode(Str::of(parse_url($request->url(), PHP_URL_PATH))->beforeLast('/details')->afterLast('/')->toString());
        $document = $this->documents[$uuid] ?? null;
        $number = $document['number'] ?? null;
        if ($number !== null && isset($this->portalCancels[$number])) {
            $this->documents[$uuid]['status'] = 'Cancelled';
            $document['status'] = 'Cancelled';
        }

        return Http::response([
            'uuid' => $uuid,
            'internalId' => $number,
            'status' => $document['status'] ?? 'Invalid',
            'rejectRequestDateTime' => $number === null ? null : ($this->rejectionRequests[$number] ?? null),
            'cancelDateTime' => $number === null ? null : ($this->portalCancels[$number] ?? null),
            'documentStatusReason' => $number !== null && isset($this->rejectionRequests[$number]) ? 'Wrong buyer' : null,
            'validationResults' => [
                'status' => 'Invalid',
                'validationSteps' => [[
                    'status' => 'Invalid',
                    'name' => 'Taxpayer validator',
                    'error' => [
                        'propertyName' => null,
                        'propertyPath' => null,
                        'errorCode' => 'Error03',
                        'error' => 'Taxpayer validation failed',
                        'innerError' => array_map(fn (array $error) => ['propertyName' => null, 'propertyPath' => $error['target'], 'errorCode' => $error['code'], 'error' => 'Invalid TIN'], $this->invalidErrors),
                    ],
                ]],
            ],
        ]);
    }

    private function search(Request $request): PromiseInterface
    {
        $number = $request->data()['searchQuery'] ?? null;
        $result = [];
        foreach ($this->documents as $uuid => $document) {
            if ($document['number'] === $number) {
                $result[] = ['uuid' => $uuid, 'submissionUid' => $document['submission_uid'], 'longId' => $document['long_id'] ?? '', 'internalId' => $number, 'status' => $document['status']];
            }
        }

        return Http::response(['result' => $result, 'metadata' => ['totalPages' => 1, 'totalCount' => count($result)]]);
    }

    private static function route(Request $request): string
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        return match (true) {
            $path === '/connect/token' => 'token',
            $path === '/api/v1.0/documentsubmissions' => 'submit',
            str_starts_with($path, '/api/v1.0/documentsubmissions/') => 'submission',
            $path === '/api/v1.0/documents/search' => 'search',
            str_ends_with($path, '/details') => 'details',
            $request->method() === 'PUT' && str_starts_with($path, '/api/v1.0/documents/state/') => 'cancel',
            default => 'other',
        };
    }

    private static function id(int $length): string
    {
        return strtoupper(Str::random($length));
    }
}
