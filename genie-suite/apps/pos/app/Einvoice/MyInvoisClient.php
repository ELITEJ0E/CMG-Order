<?php

namespace App\Einvoice;

use App\Models\Supplier;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;

/**
 * LHDN's MyInvois API over HTTP (B14a), as we read its SDK [LHDN: check every path and field]; B14b confirms it
 * against the sandbox and fixes the deltas. Each call carries the supplier's token (MyInvoisToken).
 *
 * - A 401 forgets the token and tries once more with a fresh one.
 * - What leaves no usable answer (unreachable, a timeout, a 5xx, a 429, a 401 again) is MyInvoisUnavailable; LHDN's
 *   own errors (4xx) are MyInvoisRefused.
 * - The log has the route, LHDN's status and code, numbers and UUIDs: never a document, a buyer or a body.
 */
final class MyInvoisClient implements MyInvois
{
    public function __construct(private readonly Factory $http, private readonly MyInvoisToken $token) {}

    public function submit(Supplier $supplier, array $documents): SubmissionAnswer
    {
        $response = $this->call('documentsubmissions', $supplier, fn (PendingRequest $request) => $request->post('/api/v1.0/documentsubmissions', [
            'documents' => array_map(fn (array $document) => [
                'format' => 'JSON',
                'document' => base64_encode($document['document']),
                'documentHash' => $document['hash'],
                'codeNumber' => $document['number'],
            ], $documents),
        ]));

        $uid = $response->json('submissionUid');
        if (! is_string($uid) || $uid === '') {
            Log::error('MyInvois answered a submission otherwise than its contract', ['myinvois_status' => $response->status()]);

            throw new MyInvoisUnavailable("MyInvois answered a submission with {$response->status()} and no submissionUid.", $response->status());
        }

        $accepted = [];
        foreach ((array) $response->json('acceptedDocuments', []) as $document) {
            if (is_array($document) && is_string($document['invoiceCodeNumber'] ?? null) && is_string($document['uuid'] ?? null)) {
                $accepted[$document['invoiceCodeNumber']] = $document['uuid'];
            }
        }
        $rejected = [];
        foreach ((array) $response->json('rejectedDocuments', []) as $document) {
            if (is_array($document) && is_string($document['invoiceCodeNumber'] ?? null)) {
                $rejected[$document['invoiceCodeNumber']] = self::problem(is_array($document['error'] ?? null) ? $document['error'] : []);
            }
        }

        return new SubmissionAnswer($uid, $accepted, $rejected);
    }

    public function submission(Supplier $supplier, string $submissionUid): SubmissionState
    {
        $response = $this->call('documentsubmissions/{uid}', $supplier, fn (PendingRequest $request) => $request->get('/api/v1.0/documentsubmissions/'.rawurlencode($submissionUid), ['pageNo' => 1, 'pageSize' => 100]));

        $documents = [];
        foreach ((array) $response->json('documentSummary', []) as $document) {
            if (is_array($document) && is_string($document['uuid'] ?? null)) {
                $documents[] = [
                    'uuid' => $document['uuid'],
                    'number' => is_string($document['internalId'] ?? null) ? $document['internalId'] : null,
                    'status' => is_string($document['status'] ?? null) ? $document['status'] : 'Submitted',
                    'long_id' => is_string($document['longId'] ?? null) && $document['longId'] !== '' ? $document['longId'] : null,
                ];
            }
        }

        return new SubmissionState((string) ($response->json('overallStatus') ?? 'InProgress'), $documents);
    }

    public function errors(Supplier $supplier, string $uuid): array
    {
        $response = $this->call('documents/{uuid}/details', $supplier, fn (PendingRequest $request) => $request->get('/api/v1.0/documents/'.rawurlencode($uuid).'/details'));

        $errors = [];
        foreach ((array) $response->json('validationResults.validationSteps', []) as $step) {
            $error = is_array($step) ? ($step['error'] ?? null) : null;
            if (! is_array($error)) {
                continue;
            }
            foreach ([$error, ...(is_array($error['innerError'] ?? null) ? $error['innerError'] : [])] as $one) {
                if (is_array($one) && (isset($one['errorCode']) || isset($one['propertyPath']))) {
                    $errors[] = [
                        'code' => is_string($one['errorCode'] ?? null) ? $one['errorCode'] : null,
                        'target' => is_string($one['propertyPath'] ?? null) ? $one['propertyPath'] : (is_string($one['propertyName'] ?? null) ? $one['propertyName'] : null),
                    ];
                }
            }
        }

        return $errors;
    }

    public function find(Supplier $supplier, string $number, DateTimeInterface $issuedAt): ?FoundDocument
    {
        $utc = new DateTimeZone('UTC');
        $from = DateTimeImmutable::createFromInterface($issuedAt)->setTimezone($utc)->modify('-1 day')->format('Y-m-d\TH:i:s\Z');
        $to = DateTimeImmutable::createFromInterface($issuedAt)->setTimezone($utc)->modify('+4 days')->format('Y-m-d\TH:i:s\Z');
        $response = $this->call('documents/search', $supplier, fn (PendingRequest $request) => $request->get('/api/v1.0/documents/search', [
            'issueDateFrom' => $from,
            'issueDateTo' => $to,
            'invoiceDirection' => 'Sent',
            'searchQuery' => $number,
            'pageNo' => 1,
            'pageSize' => 100,
        ]));

        foreach ((array) $response->json('result', []) as $document) {
            if (is_array($document) && ($document['internalId'] ?? null) === $number && is_string($document['uuid'] ?? null) && ($document['status'] ?? null) !== 'Invalid') {
                return new FoundDocument(
                    $document['uuid'],
                    is_string($document['submissionUid'] ?? null) ? $document['submissionUid'] : (string) ($document['submissionUID'] ?? ''),
                    is_string($document['status'] ?? null) ? $document['status'] : 'Submitted',
                    is_string($document['longId'] ?? null) && $document['longId'] !== '' ? $document['longId'] : null,
                );
            }
        }

        return null;
    }

    public function cancel(Supplier $supplier, string $uuid, string $reason): void
    {
        $this->call('documents/state/{uuid}/state', $supplier, fn (PendingRequest $request) => $request->put('/api/v1.0/documents/state/'.rawurlencode($uuid).'/state', [
            'status' => 'cancelled',
            'reason' => mb_substr($reason, 0, 300),
        ]));
    }

    public function state(Supplier $supplier, string $uuid): DocumentState
    {
        $response = $this->call('documents/{uuid}/details', $supplier, fn (PendingRequest $request) => $request->get('/api/v1.0/documents/'.rawurlencode($uuid).'/details'));
        $time = function (mixed $value): ?DateTimeImmutable {
            if (! is_string($value) || $value === '') {
                return null;
            }
            try {
                return new DateTimeImmutable($value);
            } catch (Exception) {
                return null;
            }
        };

        return new DocumentState(
            is_string($response->json('status')) ? $response->json('status') : 'Submitted',
            $time($response->json('rejectRequestDateTime')),
            $time($response->json('cancelDateTime')),
        );
    }

    public function validationUrl(string $uuid, string $longId): string
    {
        return rtrim((string) config('myinvois.portal_url'), '/').'/'.rawurlencode($uuid).'/share/'.rawurlencode($longId);
    }

    /**
     * @param  Closure(PendingRequest): Response  $send
     *
     * @throws MyInvoisUnavailable
     * @throws MyInvoisRefused
     */
    private function call(string $route, Supplier $supplier, Closure $send): Response
    {
        $url = config('myinvois.api_url');
        if (! is_string($url) || $url === '') {
            Log::error('MyInvois is not configured (myinvois.api_url)', ['myinvois_route' => $route]);

            throw new MyInvoisUnavailable('MyInvois is not configured.');
        }

        $refreshed = false;
        while (true) {
            try {
                $response = $send($this->http->baseUrl(rtrim($url, '/'))->acceptJson()->asJson()
                    ->timeout((int) config('myinvois.timeout'))
                    ->withToken($this->token->for($supplier)));
            } catch (ConnectionException $exception) {
                Log::warning('MyInvois is unreachable', ['myinvois_route' => $route, 'supplier_id' => $supplier->id, 'reason' => $exception->getMessage()]);

                throw new MyInvoisUnavailable('MyInvois is unreachable.', unanswered: true, previous: $exception);
            }

            $status = $response->status();
            if ($status === 401 && ! $refreshed) {
                $this->token->forget($supplier);
                $refreshed = true;

                continue;
            }

            if ($status === 429 || $response->serverError()) {
                Log::warning('MyInvois did not answer the call', ['myinvois_route' => $route, 'supplier_id' => $supplier->id, 'myinvois_status' => $status]);

                throw new MyInvoisUnavailable("MyInvois answered {$status}.", $status, self::retryAfter($response));
            }

            if ($response->clientError()) {
                $problem = self::problem(is_array($response->json('error')) ? $response->json('error') : ['code' => $response->json('error')]);
                Log::warning('MyInvois refused the call', ['myinvois_route' => $route, 'supplier_id' => $supplier->id, 'myinvois_status' => $status, 'myinvois_code' => $problem['code']]);

                throw new MyInvoisRefused($status, $problem['code'], "MyInvois answered {$status} {$problem['code']}.", $problem['errors']);
            }

            return $response;
        }
    }

    /**
     * LHDN's error object as the POS keeps it: its code, and its details' codes and targets; never a message that may
     * repeat a value.
     *
     * @param  array<string, mixed>  $error
     * @return array{code: string, errors: list<array{code: string|null, target: string|null}>}
     */
    private static function problem(array $error): array
    {
        $code = $error['code'] ?? $error['errorCode'] ?? null;
        $errors = [];
        foreach (is_array($error['details'] ?? null) ? $error['details'] : [] as $detail) {
            if (is_array($detail)) {
                $errors[] = [
                    'code' => is_string($detail['code'] ?? null) ? $detail['code'] : null,
                    'target' => is_string($detail['propertyPath'] ?? null) ? $detail['propertyPath'] : (is_string($detail['target'] ?? null) ? $detail['target'] : null),
                ];
            }
        }
        if ($errors === [] && (is_string($error['target'] ?? null) || is_string($error['propertyPath'] ?? null))) {
            $errors[] = ['code' => is_string($code) ? $code : null, 'target' => is_string($error['propertyPath'] ?? null) ? $error['propertyPath'] : $error['target']];
        }

        return ['code' => is_string($code) && $code !== '' ? $code : 'unknown', 'errors' => $errors];
    }

    /** A 429's `Retry-After`, in seconds. */
    private static function retryAfter(Response $response): ?int
    {
        $value = $response->header('Retry-After');

        return is_numeric($value) ? max(0, (int) $value) : null;
    }
}
