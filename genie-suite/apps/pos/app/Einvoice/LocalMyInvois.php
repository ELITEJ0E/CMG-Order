<?php

namespace App\Einvoice;

use App\Domain\Einvoice\InvoiceNumber;
use App\Models\Supplier;
use App\Models\TaxInvoice;
use DateTimeInterface;
use Illuminate\Support\Str;

/**
 * A MyInvois of its own for the dev stack (`MYINVOIS_FAKE=true`), so the app runs end to end before B14b: it takes
 * every document and answers it valid on the first poll, with made-up UUIDs and long IDs; every cancel succeeds, and no
 * buyer asks for a rejection. Never in production; tests
 * fake LHDN's HTTP instead (Tests\Support\FakeMyInvois).
 */
final class LocalMyInvois implements MyInvois
{
    public function submit(Supplier $supplier, array $documents): SubmissionAnswer
    {
        $accepted = [];
        foreach ($documents as $document) {
            InvoiceNumber::parse($document['number']);
            $accepted[$document['number']] = self::uuid();
        }

        return new SubmissionAnswer(self::uuid(), $accepted, []);
    }

    public function submission(Supplier $supplier, string $submissionUid): SubmissionState
    {
        $documents = TaxInvoice::query()->withoutGlobalScope('tenant')
            ->where(['supplier_id' => $supplier->id, 'submission_uid' => $submissionUid])
            ->get(['lhdn_uuid', 'number'])
            ->map(fn (TaxInvoice $invoice) => ['uuid' => (string) $invoice->lhdn_uuid, 'number' => $invoice->number, 'status' => 'Valid', 'long_id' => self::uuid().self::uuid()])
            ->all();

        return new SubmissionState('Valid', array_values($documents));
    }

    public function errors(Supplier $supplier, string $uuid): array
    {
        return [];
    }

    public function find(Supplier $supplier, string $number, DateTimeInterface $issuedAt): ?FoundDocument
    {
        return null;
    }

    public function cancel(Supplier $supplier, string $uuid, string $reason): void {}

    public function state(Supplier $supplier, string $uuid): DocumentState
    {
        return new DocumentState('Valid');
    }

    public function validationUrl(string $uuid, string $longId): string
    {
        return rtrim((string) (config('myinvois.portal_url') ?: 'https://preprod.myinvois.hasil.gov.my'), '/').'/'.$uuid.'/share/'.$longId;
    }

    /** 26 capital letters and digits, as LHDN's UUIDs look. */
    private static function uuid(): string
    {
        return strtoupper(Str::random(26));
    }
}
