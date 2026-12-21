<?php

namespace App\Receipts;

use App\Models\ReceiptEmail;
use App\Tenancy\CurrentTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends an email receipt, then forgets its address (PDPA): the job carries only the email's ID, never the address, so
 * the queue never holds it. A mail that fails every try is marked failed, and its address forgotten too.
 */
final class SendReceiptEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $receiptEmailId) {}

    public function handle(Receipts $receipts): void
    {
        $email = $this->email();
        if ($email === null || $email->status !== ReceiptEmailStatus::Pending || $email->address === null) {
            return;
        }

        CurrentTenant::run($email->tenant_id, function () use ($email, $receipts): void {
            Mail::to($email->address)->send(new ReceiptMail($receipts->document($email->order, $email->payment_id)));
        });

        $email->forceFill(['status' => ReceiptEmailStatus::Sent, 'sent_at' => now(), 'address' => null])->save();
    }

    public function failed(?Throwable $exception): void
    {
        $this->email()?->forceFill(['status' => ReceiptEmailStatus::Failed, 'failed_at' => now(), 'address' => null])->save();
    }

    private function email(): ?ReceiptEmail
    {
        return ReceiptEmail::query()->withoutGlobalScope('tenant')->find($this->receiptEmailId);
    }
}
