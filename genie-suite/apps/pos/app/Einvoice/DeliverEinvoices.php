<?php

namespace App\Einvoice;

use App\Models\EinvoiceOutboxRow;
use App\Models\Supplier;
use App\Models\TaxInvoice;
use App\Outbox\Backoff;
use App\Outbox\OutboxStatus;
use App\Tenancy\CurrentTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Takes a supplier's tax invoices to LHDN (B14a): its due `submit` rows, then its due `poll` rows; then its `cancel`
 * and `watch` rows (B14c). One run at a time per supplier; it retries by rows, not by job.
 *
 * - **Submit**, oldest first, in submissions of up to 100 documents within 5 MB, at most 10 a run. A refund note waits
 *   until its invoice is valid (it references the invoice's LHDN UUID), its document built then. Accepted: `submitted`,
 *   a poll queued. Refused in the submission: `invalid`, with LHDN's codes and paths. A submission that went with no
 *   answer back (a timeout) may have been taken: before sending it again, the row looks its number up, as it does after
 *   LHDN calls it a duplicate.
 * - **Poll**, per submission: `valid` (the validation link stored, the buyer's email queued), `invalid` (the document's
 *   errors stored), or still validating: polled again after 5, 15, 60 and 300 seconds, then hourly. A full invoice
 *   found valid is watched at 24, 48 and 71 hours (`myinvois.watch_after`).
 * - **Cancel** (B14c), a valid document the Back Office cancels: LHDN's yes makes it `cancelled` (a consolidated
 *   invoice's orders released for the next build); its refusal fails the row, the document still valid, its `problem`
 *   `cancel_refused` with LHDN's code; unavailable until the 72 hours are over, `cancel_window_passed`. A row whose
 *   document is no longer valid is done.
 * - **Watch** (B14c), a valid full invoice's details: its buyer's rejection request is recorded (shown in the Back
 *   Office, not acted on); a document cancelled in LHDN's portal becomes `cancelled`.
 * - Unreachable, a timeout, a 5xx, a 429, a 401 after a fresh token: the row backs off (App\Outbox\Backoff); past its
 *   `give_up_at` (a submission 72 hours, a poll 24) it is `failed`, a critical log. A 401 or 403 that a fresh token does
 *   not cure (credentials, or Genie not authorised as the supplier's intermediary) parks the supplier's rows:
 *   `pos:einvoice-outbox` tries them again hourly. Another 4xx fails the rows at once, logged: the document or the
 *   supplier's data is wrong.
 *
 * Every change of an invoice's status puts its `tax_invoice` record on the outlet's feed (no command). Logs carry
 * numbers, UUIDs and LHDN's codes, never a document or a buyer.
 */
final class DeliverEinvoices implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $uniqueFor = 600;

    public function __construct(public readonly string $supplierId) {}

    public function uniqueId(): string
    {
        return $this->supplierId;
    }

    public function handle(MyInvois $myinvois, TaxInvoices $invoices): void
    {
        $supplier = Supplier::query()->withoutGlobalScope('tenant')->find($this->supplierId);
        if ($supplier === null) {
            return;
        }

        CurrentTenant::run($supplier->tenant_id, function () use ($supplier, $myinvois, $invoices): void {
            // An invoice found valid frees its refund notes: they go in the same run.
            if (! $this->submit($supplier, $myinvois, $invoices)) {
                return;
            }
            if ($this->poll($supplier, $myinvois, $invoices) && ! $this->submit($supplier, $myinvois, $invoices)) {
                return;
            }
            if ($this->cancel($supplier, $myinvois, $invoices)) {
                $this->watch($supplier, $myinvois, $invoices);
            }
        });
    }

    /** Sends the due submissions; false when the supplier's rows were parked (nothing more to try now). */
    private function submit(Supplier $supplier, MyInvois $myinvois, TaxInvoices $invoices): bool
    {
        for ($run = 0; $run < (int) config('myinvois.batches_per_run'); $run++) {
            $batch = [];
            $bytes = 0;
            foreach ($this->due(OutboxAction::Submit) as $row) {
                $invoice = $row->taxInvoice;
                if ($invoice->status !== InvoiceStatus::Issued) {
                    // Found by a lookup, corrected, or withdrawn meanwhile: nothing left to send.
                    $this->done($row);

                    continue;
                }
                if (! $this->ready($row, $invoice, $invoices)) {
                    continue;
                }
                if ($row->last_error === 'unanswered' && $this->found($supplier, $row, $invoice, $myinvois, $invoices)) {
                    continue;
                }

                $size = (int) ceil(strlen((string) $invoice->document) / 3) * 4;
                if (count($batch) >= (int) config('myinvois.submit_batch') || ($batch !== [] && $bytes + $size > (int) config('myinvois.submit_bytes'))) {
                    break;
                }
                $batch[] = $row;
                $bytes += $size;
            }

            if ($batch === []) {
                return true;
            }
            if (! $this->send($supplier, new Collection($batch), $myinvois, $invoices)) {
                return false;
            }
        }

        return true;
    }

    /**
     * A note (refund, credit, consolidated refund) is ready once its invoice is valid: its document is built then.
     * Until then it waits, its time to give up starting again.
     */
    private function ready(EinvoiceOutboxRow $row, TaxInvoice $invoice, TaxInvoices $invoices): bool
    {
        if (! $invoice->kind->isNote()) {
            return $invoice->document !== null;
        }

        $of = $invoice->invoice()->first();
        if ($of?->status !== InvoiceStatus::Valid || $of->lhdn_uuid === null) {
            // Its invoice on its way: soon; invalid or given up, it waits for the correction or the retry, hourly.
            $wait = in_array($of?->status, [InvoiceStatus::Issued, InvoiceStatus::Submitted], true) ? 300 : 3600;
            $row->forceFill(['next_attempt_at' => now()->addSeconds($wait), 'give_up_at' => now()->addHours(OutboxAction::Submit->giveUpHours())])->save();

            return false;
        }
        if ($invoice->document === null) {
            $invoices->compose($invoice);
        }

        return true;
    }

    /** Looks the invoice up by its number; found, it goes on as submitted. False when not found (send it). */
    private function found(Supplier $supplier, EinvoiceOutboxRow $row, TaxInvoice $invoice, MyInvois $myinvois, TaxInvoices $invoices): bool
    {
        try {
            $found = $myinvois->find($supplier, (string) $invoice->number, $invoice->issued_at ?? now());
        } catch (MyInvoisUnavailable $exception) {
            $this->retryLater($row, $invoice, 'unanswered', $exception->retryAfter, $invoices);

            return true;
        } catch (MyInvoisRefused $exception) {
            $this->retryLater($row, $invoice, 'unanswered', null, $invoices);

            return true;
        }

        if ($found === null) {
            return false;
        }

        Log::info('Found an e-invoice LHDN took without answering', ['supplier_id' => $supplier->id, 'number' => $invoice->number, 'lhdn_uuid' => $found->uuid]);
        $this->submitted($row, $invoice, $found->uuid, $found->submissionUid, $invoices);

        return true;
    }

    /**
     * @param  Collection<int, EinvoiceOutboxRow>  $rows
     * @return bool false when the supplier's rows were parked, or the batch failed: stop this run
     */
    private function send(Supplier $supplier, Collection $rows, MyInvois $myinvois, TaxInvoices $invoices): bool
    {
        try {
            $answer = $myinvois->submit($supplier, $rows->map(fn (EinvoiceOutboxRow $row) => [
                'number' => (string) $row->taxInvoice->number,
                'document' => (string) $row->taxInvoice->document,
                'hash' => (string) $row->taxInvoice->document_hash,
            ])->values()->all());
        } catch (MyInvoisUnavailable $exception) {
            foreach ($rows as $row) {
                $this->retryLater($row, $row->taxInvoice, $exception->unanswered ? 'unanswered' : "unavailable {$exception->status}", $exception->retryAfter, $invoices);
            }

            return false;
        } catch (MyInvoisRefused $exception) {
            if ($exception->isAuthorisation()) {
                $this->park($supplier, $exception);

                return false;
            }
            if ($exception->isDuplicate()) {
                // LHDN has these already: look them up next time.
                foreach ($rows as $row) {
                    $row->forceFill(['last_error' => 'unanswered', 'next_attempt_at' => now()])->save();
                }

                return true;
            }
            foreach ($rows as $row) {
                $this->fail($row, $row->taxInvoice, "{$exception->status} {$exception->errorCode}", ['code' => $exception->errorCode, 'errors' => $exception->errors], $invoices);
            }

            return false;
        }

        foreach ($rows as $row) {
            $invoice = $row->taxInvoice;
            $number = (string) $invoice->number;
            if (isset($answer->accepted[$number])) {
                $this->submitted($row, $invoice, $answer->accepted[$number], $answer->submissionUid, $invoices);
            } elseif (isset($answer->rejected[$number]) && in_array($answer->rejected[$number]['code'], MyInvoisRefused::DUPLICATE, true)) {
                $row->forceFill(['last_error' => 'unanswered', 'next_attempt_at' => now()])->save();
            } elseif (isset($answer->rejected[$number])) {
                Log::warning('LHDN refused an e-invoice in its submission', ['supplier_id' => $supplier->id, 'number' => $number, 'myinvois_code' => $answer->rejected[$number]['code']]);
                DB::transaction(function () use ($row, $invoice, $answer, $number, $invoices): void {
                    $invoice->forceFill(['status' => InvoiceStatus::Invalid, 'problem' => $answer->rejected[$number]])->save();
                    $row->forceFill(['status' => OutboxStatus::Rejected, 'attempts' => $row->attempts + 1, 'last_error' => "rejected {$answer->rejected[$number]['code']}"])->save();
                    $invoices->publish($invoice, null);
                });
            } else {
                $this->retryLater($row, $invoice, 'unanswered', null, $invoices);
            }
        }

        return true;
    }

    /** Polls the due submissions; true when an invoice was found valid. */
    private function poll(Supplier $supplier, MyInvois $myinvois, TaxInvoices $invoices): bool
    {
        $validated = false;
        $rows = $this->due(OutboxAction::Poll);
        foreach ($rows->groupBy(fn (EinvoiceOutboxRow $row) => (string) $row->taxInvoice->submission_uid) as $uid => $group) {
            if ($uid === '') {
                $group->each(fn (EinvoiceOutboxRow $row) => $this->done($row));

                continue;
            }

            try {
                $state = $myinvois->submission($supplier, $uid);
            } catch (MyInvoisUnavailable $exception) {
                foreach ($group as $row) {
                    $this->retryLater($row, $row->taxInvoice, "unavailable {$exception->status}", $exception->retryAfter, $invoices);
                }

                continue;
            } catch (MyInvoisRefused $exception) {
                if ($exception->isAuthorisation()) {
                    $this->park($supplier, $exception);

                    return false;
                }
                foreach ($group as $row) {
                    $this->fail($row, $row->taxInvoice, "{$exception->status} {$exception->errorCode}", ['code' => $exception->errorCode, 'errors' => $exception->errors], $invoices);
                }

                continue;
            }

            foreach ($group as $row) {
                $validated = $this->polled($supplier, $row, $row->taxInvoice, $state->document((string) $row->taxInvoice->lhdn_uuid), $myinvois, $invoices) || $validated;
            }
        }

        return $validated;
    }

    /**
     * @param  array{uuid: string, number: string|null, status: string, long_id: string|null}|null  $document
     * @return bool whether it was found valid
     */
    private function polled(Supplier $supplier, EinvoiceOutboxRow $row, TaxInvoice $invoice, ?array $document, MyInvois $myinvois, TaxInvoices $invoices): bool
    {
        $status = strtolower($document['status'] ?? '');

        if ($status === 'valid' && $document['long_id'] !== null) {
            DB::transaction(function () use ($row, $invoice, $document, $myinvois, $invoices): void {
                $invoice->forceFill([
                    'status' => InvoiceStatus::Valid,
                    'long_id' => $document['long_id'],
                    'validation_url' => $myinvois->validationUrl((string) $invoice->lhdn_uuid, $document['long_id']),
                    'validated_at' => now(),
                    'problem' => null,
                ])->save();
                $this->done($row);
                $invoices->publish($invoice, null);
                if ($invoice->kind === InvoiceKind::Invoice && ($invoice->buyer['email'] ?? null) !== null) {
                    SendTaxInvoiceEmail::dispatch($invoice->tenant_id, $invoice->id)->afterCommit();
                }
                // A full invoice's buyer may ask LHDN to reject it within 72 hours: read its details on the way.
                if ($invoice->kind === InvoiceKind::Invoice) {
                    foreach ((array) config('myinvois.watch_after') as $seconds) {
                        $invoices->queue($invoice, OutboxAction::Watch, (int) $seconds);
                    }
                }
                // Its refund notes waiting for it are due now.
                EinvoiceOutboxRow::query()
                    ->where(['action' => OutboxAction::Submit, 'status' => OutboxStatus::Pending])
                    ->whereIn('tax_invoice_id', TaxInvoice::query()->where('references_id', $invoice->id)->select('id'))
                    ->update(['next_attempt_at' => now(), 'updated_at' => now()]);
            });
            Log::info('LHDN validated an e-invoice', ['supplier_id' => $supplier->id, 'number' => $invoice->number, 'lhdn_uuid' => $invoice->lhdn_uuid]);

            return true;
        }

        if ($status === 'invalid') {
            try {
                $errors = $myinvois->errors($supplier, (string) $invoice->lhdn_uuid);
            } catch (MyInvoisUnavailable|MyInvoisRefused) {
                $errors = [];
            }
            Log::warning('LHDN found an e-invoice invalid', ['supplier_id' => $supplier->id, 'number' => $invoice->number, 'lhdn_uuid' => $invoice->lhdn_uuid, 'myinvois_codes' => array_column($errors, 'code')]);
            DB::transaction(function () use ($row, $invoice, $errors, $invoices): void {
                $invoice->forceFill(['status' => InvoiceStatus::Invalid, 'problem' => ['code' => 'invalid', 'errors' => $errors]])->save();
                $this->done($row);
                $invoices->publish($invoice, null);
            });

            return false;
        }

        if ($status === 'cancelled') {
            DB::transaction(function () use ($row, $invoice, $invoices): void {
                $this->done($row);
                $invoices->cancelled($invoice);
            });

            return false;
        }

        // Still validating.
        $attempts = $row->attempts + 1;
        if ($row->give_up_at->lte(now())) {
            $this->fail($row, $invoice, 'not validated', ['code' => 'not_validated', 'errors' => []], $invoices);

            return false;
        }
        $schedule = (array) config('myinvois.poll_after');
        $row->forceFill(['attempts' => $attempts, 'next_attempt_at' => now()->addSeconds((int) ($schedule[$attempts] ?? 3600)), 'last_error' => null])->save();

        return false;
    }

    /** Cancels the due documents at LHDN; false when the supplier's rows were parked. */
    private function cancel(Supplier $supplier, MyInvois $myinvois, TaxInvoices $invoices): bool
    {
        foreach ($this->due(OutboxAction::Cancel) as $row) {
            $invoice = $row->taxInvoice;
            if ($invoice->status !== InvoiceStatus::Valid || $invoice->lhdn_uuid === null) {
                // Cancelled in LHDN's portal meanwhile, or found so by a watch: nothing left to do.
                $this->done($row);

                continue;
            }

            try {
                $myinvois->cancel($supplier, $invoice->lhdn_uuid, (string) $invoice->reason);
            } catch (MyInvoisUnavailable $exception) {
                $this->retryLater($row, $invoice, "unavailable {$exception->status}", $exception->retryAfter, $invoices);

                continue;
            } catch (MyInvoisRefused $exception) {
                if ($exception->isAuthorisation()) {
                    $this->park($supplier, $exception);

                    return false;
                }
                $errors = $exception->errors !== [] ? $exception->errors : [['code' => $exception->errorCode, 'target' => null]];
                $this->fail($row, $invoice, "{$exception->status} {$exception->errorCode}", ['code' => 'cancel_refused', 'errors' => $errors], $invoices);

                continue;
            }

            Log::info('LHDN cancelled an e-invoice', ['supplier_id' => $supplier->id, 'number' => $invoice->number, 'lhdn_uuid' => $invoice->lhdn_uuid]);
            DB::transaction(function () use ($row, $invoice, $invoices): void {
                $this->done($row);
                $invoices->cancelled($invoice);
            });
        }

        return true;
    }

    /** Reads the due watched documents' details: a buyer's rejection request, a cancellation in LHDN's portal. */
    private function watch(Supplier $supplier, MyInvois $myinvois, TaxInvoices $invoices): void
    {
        foreach ($this->due(OutboxAction::Watch) as $row) {
            $invoice = $row->taxInvoice;
            if ($invoice->status !== InvoiceStatus::Valid || $invoice->lhdn_uuid === null) {
                $this->done($row);

                continue;
            }

            try {
                $state = $myinvois->state($supplier, $invoice->lhdn_uuid);
            } catch (MyInvoisUnavailable|MyInvoisRefused $exception) {
                if ($exception instanceof MyInvoisRefused && $exception->isAuthorisation()) {
                    $this->park($supplier, $exception);

                    return;
                }
                if ($row->give_up_at->lte(now())) {
                    // Only a look: past the 72 hours there is nothing a buyer can still ask.
                    Log::warning('Stopped watching an e-invoice LHDN did not answer for', ['supplier_id' => $supplier->id, 'number' => $invoice->number]);
                    $row->forceFill(['status' => OutboxStatus::Failed, 'attempts' => $row->attempts + 1, 'last_error' => $exception->getMessage()])->save();
                } else {
                    $row->forceFill(['attempts' => $row->attempts + 1, 'next_attempt_at' => now()->addSeconds(Backoff::seconds($row->attempts + 1, $exception instanceof MyInvoisUnavailable ? $exception->retryAfter : null)), 'last_error' => 'unavailable'])->save();
                }

                continue;
            }

            DB::transaction(function () use ($supplier, $row, $invoice, $state, $invoices): void {
                $this->done($row);
                if ($state->isCancelled()) {
                    Log::warning('An e-invoice was cancelled in LHDN\'s portal', ['supplier_id' => $supplier->id, 'number' => $invoice->number, 'lhdn_uuid' => $invoice->lhdn_uuid]);
                    $invoices->cancelled($invoice);
                } elseif ($state->rejectRequestedAt !== null && $invoice->rejection_requested_at === null) {
                    Log::warning('A buyer asked LHDN to reject an e-invoice', ['supplier_id' => $supplier->id, 'number' => $invoice->number, 'lhdn_uuid' => $invoice->lhdn_uuid]);
                    $invoice->forceFill(['rejection_requested_at' => $state->rejectRequestedAt])->save();
                }
            });
        }
    }

    private function submitted(EinvoiceOutboxRow $row, TaxInvoice $invoice, string $uuid, string $submissionUid, TaxInvoices $invoices): void
    {
        DB::transaction(function () use ($row, $invoice, $uuid, $submissionUid, $invoices): void {
            $invoice->forceFill(['status' => InvoiceStatus::Submitted, 'lhdn_uuid' => $uuid, 'submission_uid' => $submissionUid, 'problem' => null])->save();
            $this->done($row);
            $invoices->queue($invoice, OutboxAction::Poll, (int) (((array) config('myinvois.poll_after'))[0] ?? 5));
            $invoices->publish($invoice, null);
        });
    }

    private function done(EinvoiceOutboxRow $row): void
    {
        $row->forceFill(['status' => OutboxStatus::Delivered, 'attempts' => $row->attempts + 1, 'delivered_at' => now(), 'last_error' => null])->save();
    }

    /** Waits before the row's next attempt; past its time to give up, it fails. */
    private function retryLater(EinvoiceOutboxRow $row, TaxInvoice $invoice, string $error, ?int $retryAfter, TaxInvoices $invoices): void
    {
        $attempts = $row->attempts + 1;
        if ($row->give_up_at->lte(now())) {
            $code = match ($row->action) {
                OutboxAction::Submit => 'not_submitted',
                OutboxAction::Cancel => 'cancel_window_passed',
                default => 'not_validated',
            };
            $this->fail($row, $invoice, $error, ['code' => $code, 'errors' => []], $invoices);

            return;
        }

        $row->forceFill(['attempts' => $attempts, 'next_attempt_at' => now()->addSeconds(Backoff::seconds($attempts, $retryAfter)), 'last_error' => $error])->save();
    }

    /** @param  array{code: string, errors: list<array{code: string|null, target: string|null}>}  $problem */
    private function fail(EinvoiceOutboxRow $row, TaxInvoice $invoice, string $error, array $problem, TaxInvoices $invoices): void
    {
        Log::critical('Gave up taking an e-invoice to LHDN', ['supplier_id' => $invoice->supplier_id, 'tax_invoice_id' => $invoice->id, 'number' => $invoice->number, 'action' => $row->action->value, 'error' => $error]);
        DB::transaction(function () use ($row, $invoice, $error, $problem, $invoices): void {
            $row->forceFill(['status' => OutboxStatus::Failed, 'attempts' => $row->attempts + 1, 'last_error' => $error])->save();
            $invoice->forceFill(['problem' => $problem])->save();
            $invoices->publish($invoice, null);
        });
    }

    private function park(Supplier $supplier, MyInvoisRefused $exception): void
    {
        Log::error('MyInvois refuses the supplier\'s credentials: its e-invoices wait', ['supplier_id' => $supplier->id, 'myinvois_status' => $exception->status, 'myinvois_code' => $exception->errorCode]);
        $this->rows()->where('status', OutboxStatus::Pending)
            ->update(['status' => OutboxStatus::Parked, 'last_error' => "{$exception->status} {$exception->errorCode}", 'updated_at' => now()]);
    }

    /** @return Collection<int, EinvoiceOutboxRow> */
    private function due(OutboxAction $action): Collection
    {
        return $this->rows()
            ->where(['action' => $action, 'status' => OutboxStatus::Pending])
            ->where('next_attempt_at', '<=', now())
            ->with('taxInvoice')
            ->orderBy('id')
            ->limit(500)
            ->get();
    }

    /** @return Builder<EinvoiceOutboxRow> the supplier's rows */
    private function rows(): Builder
    {
        return EinvoiceOutboxRow::query()->whereIn('tax_invoice_id', TaxInvoice::query()->where('supplier_id', $this->supplierId)->select('id'));
    }
}
