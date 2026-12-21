<?php

namespace App\Messaging\Whatsapp;

use App\Broadcasting\Whatsapp\TemplateStatus;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Str;

/**
 * Stands in for a WhatsApp Business provider until one is chosen (K2b), never in production.
 *
 * Its Meta approves a template a while after it is submitted (`FAKE_WHATSAPP_REVIEW_SECONDS`), so Waiting can be seen,
 * and rejects one whose text holds `#reject`. It keeps each message for the Fake phone, and reports it delivered a
 * moment later (`FAKE_WHATSAPP_REPORT_SECONDS`), except by the number's last digits, so every failure can be seen:
 * `0` is not on WhatsApp (reported failed, and handed on), `98` is held back by Meta's marketing limit (reported
 * failed), and `99` is a wrong number (refused when sent).
 */
final readonly class FakeWhatsappGateway implements WhatsappGateway
{
    /** Put in a template's text to have the fake Meta reject it. */
    public const string REJECT = '#reject';

    public const string REJECTION = 'The template does not follow WhatsApp\'s Business Messaging Policy.';

    private const string KEY = 'fake-whatsapp:messages';

    /** The Fake phone shows the latest messages only. */
    private const int KEEP = 200;

    public function __construct(
        private Repository $cache,
        private string $rate = '38',
        private int $dailyLimit = 10000,
        private int $reviewSeconds = 0,
        private int $reportSeconds = 0,
    ) {}

    public function name(): string
    {
        return 'fake';
    }

    public function ratePerMessage(): string
    {
        return $this->rate;
    }

    public function dailyLimit(int $tenantId): int
    {
        return $this->dailyLimit;
    }

    public function submitTemplate(TemplateSubmission $submission): string
    {
        $id = 'fake-template-'.Str::uuid();
        $text = $submission->content->headerText.' '.$submission->content->body;
        $rejected = str_contains(mb_strtolower($text), self::REJECT);

        FakeMetaReview::dispatch($this->name(), $id, $rejected ? TemplateStatus::Rejected : TemplateStatus::Approved, $rejected ? self::REJECTION : null)
            ->delay(now()->addSeconds($this->reviewSeconds))
            ->afterCommit();

        return $id;
    }

    public function send(int $tenantId, array $messages): array
    {
        $outcomes = [];
        $received = [];
        $reports = [];

        foreach ($messages as $key => $message) {
            if (str_ends_with($message->phone, '99')) {
                $outcomes[$key] = WhatsappOutcome::refused(WhatsappFailure::WrongNumber, '(#131026) Message undeliverable.');

                continue;
            }

            $id = 'fake-wamid-'.Str::uuid();
            $outcomes[$key] = WhatsappOutcome::accepted($id);
            $reports[$id] = match (true) {
                str_ends_with($message->phone, '0') => WhatsappFailure::NotOnWhatsapp,
                str_ends_with($message->phone, '98') => WhatsappFailure::MarketingLimit,
                default => null,
            };

            if ($reports[$id] === null) {
                $received[] = ['id' => $id, 'tenantId' => $tenantId, 'phone' => $message->phone, 'template' => $message->templateName, 'text' => $message->text(), 'at' => now()->toIso8601String()];
            }
        }

        $this->keep($received);

        if ($reports !== []) {
            FakeWhatsappReport::dispatch($this->name(), array_map(fn (?WhatsappFailure $failure): ?string => $failure?->value, $reports))
                ->delay(now()->addSeconds($this->reportSeconds))
                ->afterCommit();
        }

        return $outcomes;
    }

    /**
     * The messages delivered, newest first.
     *
     * @return list<array{id: string, tenantId: int, phone: string, template: string, text: string, at: string}>
     */
    public function all(): array
    {
        return $this->cache->get(self::KEY, []);
    }

    /**
     * @param  list<array<string, mixed>>  $messages  newest first
     */
    private function keep(array $messages): void
    {
        if ($messages !== []) {
            $this->cache->forever(self::KEY, array_slice([...array_reverse($messages), ...$this->all()], 0, self::KEEP));
        }
    }
}
