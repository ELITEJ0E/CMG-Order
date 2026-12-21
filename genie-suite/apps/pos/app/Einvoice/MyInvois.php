<?php

namespace App\Einvoice;

use App\Models\Supplier;
use DateTimeInterface;

/**
 * LHDN's MyInvois as the POS uses it (B14a): submit documents, poll a submission, read a document's validation errors,
 * and find a document by our number. MyInvoisClient over HTTP; LocalMyInvois for the dev stack (`MYINVOIS_FAKE`);
 * tests fake the HTTP (Tests\Support\FakeMyInvois). B14c adds cancel and a document's state, B14b TIN validation.
 */
interface MyInvois
{
    /**
     * @param  list<array{number: string, document: string, hash: string}>  $documents  the encoded documents
     *
     * @throws MyInvoisUnavailable
     * @throws MyInvoisRefused
     */
    public function submit(Supplier $supplier, array $documents): SubmissionAnswer;

    /**
     * @throws MyInvoisUnavailable
     * @throws MyInvoisRefused
     */
    public function submission(Supplier $supplier, string $submissionUid): SubmissionState;

    /**
     * Why LHDN found the document invalid: its error codes and property paths, never a value.
     *
     * @return list<array{code: string|null, target: string|null}>
     *
     * @throws MyInvoisUnavailable
     * @throws MyInvoisRefused
     */
    public function errors(Supplier $supplier, string $uuid): array;

    /**
     * The document the supplier sent under the number, issued around `$issuedAt`; null when LHDN has none.
     *
     * @throws MyInvoisUnavailable
     * @throws MyInvoisRefused
     */
    public function find(Supplier $supplier, string $number, DateTimeInterface $issuedAt): ?FoundDocument;

    /**
     * Cancels a valid document, within 72 hours of its validation [LHDN: check 23]: LHDN's refusal (the period over,
     * the wrong state, a note referencing it) is MyInvoisRefused with its code.
     *
     * @param  string  $reason  300 characters at most
     *
     * @throws MyInvoisUnavailable
     * @throws MyInvoisRefused
     */
    public function cancel(Supplier $supplier, string $uuid, string $reason): void;

    /**
     * The document's status, its buyer's rejection request and its cancellation [LHDN: check 27].
     *
     * @throws MyInvoisUnavailable
     * @throws MyInvoisRefused
     */
    public function state(Supplier $supplier, string $uuid): DocumentState;

    /** LHDN's validation link (the QR's content) for a valid document. */
    public function validationUrl(string $uuid, string $longId): string;
}
