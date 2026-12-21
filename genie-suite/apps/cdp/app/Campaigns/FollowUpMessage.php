<?php

namespace App\Campaigns;

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastText;
use App\Broadcasting\Whatsapp\StarterTemplate;
use App\Broadcasting\Whatsapp\WhatsappTemplate;
use App\Campaigns\Builder\PlanMessage;
use App\Messaging\Fill;
use App\Messaging\FillSource;
use App\Messaging\MessageChannel;
use App\Messaging\Whatsapp\TemplateBlank;

/**
 * What a Campaign's Follow Up sends (CDP prototype v1.1 `campaign.html` `drawFU`, CP-41): the Beely starter Reminder
 * when the Campaign gives a Voucher, else No voucher: come by soon, on the channels its latest send used. SMS and push
 * say the starter's text, as the builder mirrors a template (`smsFrom`, `pushFrom` in `campaignBuilder.ts`); each blank
 * keeps the send's fill, or starts from the Member's own value. Until Meta has approved the Tenant's copy of that
 * starter, the Follow Up sends the message its latest send went out with (K6c-2).
 */
final readonly class FollowUpMessage
{
    /**
     * @param  WhatsappTemplate|null  $template  the starter, approved; null to send the latest send's message again
     * @param  array<string, mixed>  $columns  the Follow Up's message columns (CampaignLifecycle::MESSAGE)
     */
    private function __construct(public ?WhatsappTemplate $template, public array $columns) {}

    public static function starter(Campaign $campaign): StarterTemplate
    {
        return $campaign->voucher_id === null ? StarterTemplate::MessageOnly : StarterTemplate::Reminder;
    }

    /**
     * The Follow Up of a Campaign whose latest first send (not a Follow Up) is the one given.
     */
    public static function of(Campaign $campaign, Broadcast $latest): self
    {
        $template = WhatsappTemplate::query()->active()->with('sendable')
            ->where('meta_name', self::starter($campaign)->metaName())
            ->first();
        $version = $template?->sendable;

        if ($template === null || $version === null) {
            return new self(null, $latest->only(CampaignLifecycle::MESSAGE));
        }

        $channels = $latest->channels?->values()->all() ?? [];
        $body = $version->body;
        $sms = in_array(MessageChannel::Sms, $channels, true);
        $push = in_array(MessageChannel::Push, $channels, true) ? self::push($body) : null;
        $fills = [];

        foreach ($latest->fills ?? [] as $blank => $fill) {
            $fills[$blank] = Fill::fromArray($fill);
        }

        foreach (TemplateBlank::in($body) as $blank) {
            $fills[$blank] ??= self::fill($blank);
        }

        $message = new PlanMessage(
            voucherId: $campaign->voucher_id,
            channels: $channels,
            whatsappTemplateId: in_array(MessageChannel::Whatsapp, $channels, true) ? $template->id : null,
            fills: $fills,
            smsBody: $sms ? self::sms($body) : null,
            noAppBody: $sms ? $latest->no_app_body : null,
            pushTitle: $push === null ? null : ($push['title'] !== '' ? $push['title'] : $campaign->name),
            pushBody: $push['body'] ?? null,
        );

        return new self($template, $message->columns());
    }

    /**
     * The SMS a WhatsApp text becomes (`smsFrom`): without WhatsApp's styles. The head and opt-out link are added as
     * it is sent.
     */
    public static function sms(string $body): string
    {
        return trim((string) preg_replace('/\s+\n/', "\n", self::unstyled($body)));
    }

    /**
     * A push from a text (`pushFrom`): its first sentence is the title, the sentences after it up to 110 characters
     * the text; a text of one sentence is the text alone.
     *
     * @return array{title: string, body: string}|null
     */
    public static function push(string $body): ?array
    {
        preg_match_all('/[^.!?]+[.!?]?/', trim((string) preg_replace('/\s+/', ' ', self::unstyled($body))), $matches);
        $parts = $matches[0];

        if ($parts === []) {
            return null;
        }

        $first = trim(array_shift($parts));

        if ($parts === []) {
            return ['title' => '', 'body' => $first];
        }

        $text = '';

        foreach ($parts as $part) {
            $next = $text === '' ? trim($part) : $text.' '.trim($part);

            if (trim($part) !== '' && mb_strlen($next) <= 110) {
                $text = $next;
            }
        }

        return ['title' => $first, 'body' => $text];
    }

    /**
     * The fill a blank starts from (`defaultFill`): the Member's own value where there is one, else the Campaign's.
     */
    private static function fill(string $blank): Fill
    {
        return match ($blank) {
            'first_name' => new Fill(FillSource::FirstName, __('there')),
            'last_outlet' => new Fill(FillSource::LastOutlet, BroadcastText::brand()),
            'points_balance' => new Fill(FillSource::PointsBalance, __('your')),
            'voucher_name' => new Fill(FillSource::VoucherName, __('your treat')),
            'voucher_expiry' => new Fill(FillSource::VoucherExpiry, __('soon')),
            default => new Fill(FillSource::Text, '-', ''),
        };
    }

    /** WhatsApp text without its *bold*, _italic_ and ~strike~ marks; a blank keeps its own underscores. */
    private static function unstyled(string $text): string
    {
        $parts = preg_split('/(\{\{\s*[a-z0-9_]+\s*\}\})/i', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];

        return implode('', array_map(fn (string $part, int $i): string => $i % 2 === 1 ? $part : str_replace(['*', '_', '~'], '', $part), $parts, array_keys($parts)));
    }
}
