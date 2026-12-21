<?php

namespace App\Campaigns;

use App\Automations\AutomationRun;
use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastPush;
use App\Broadcasting\BroadcastStatus;
use App\Broadcasting\BroadcastText;
use App\Broadcasting\Whatsapp\TemplateStatus;
use App\Customer\Messaging\BroadcastMessages;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Offers\CannotGiveOffer;
use App\Customer\Offers\IssueSource;
use App\Customer\Offers\Offer;
use App\Customer\Offers\Offers;
use App\Customer\Push\OutgoingPush;
use App\Customer\Push\PushLink;
use App\Customer\Vouchers\VoucherWallets;
use App\Messaging\BroadcastSms;
use App\Messaging\Fill;
use App\Messaging\FillSource;
use App\Messaging\MessageChannel;
use App\Messaging\PushText;
use App\Messaging\SmsText;
use App\Messaging\Whatsapp\TemplateBlank;
use App\Messaging\Whatsapp\WhatsappText;
use LogicException;

/**
 * What a Campaign's Broadcast and an Automation run both do (slice 10; K8a): give each Member the offer, a Voucher in
 * their Wallet or points they can earn (slice 13g), then send them the message on the first of its channels that
 * reaches them (D6, ADR-046). Its two databases share no transaction, so each step is keyed by what sent it and does
 * nothing the second time: a step that failed is simply tried again.
 */
final readonly class Outreach
{
    public function __construct(private Offers $offers, private BroadcastMessages $messages, private MessagingSettings $messaging) {}

    /**
     * Staff's text as it would be sent now, or why it cannot be: the Tenant's name may have changed since it was
     * written (slice 9, D15).
     *
     * @throws CannotSendBroadcast
     */
    public static function compose(string $body): SmsText
    {
        $text = BroadcastText::compose($body, BroadcastText::brand());

        if (($refusal = BroadcastText::refusal($text)) !== null) {
            throw new CannotSendBroadcast($refusal);
        }

        return $text;
    }

    /**
     * Refuses a Broadcast's reviewed texts that run, with the Members' opt-out links, to more parts than may be sent
     * (K2c). Neither is ever sent without the link.
     *
     * @throws CannotSendBroadcast
     */
    public static function checkFits(Broadcast $broadcast): void
    {
        foreach ([$broadcast->sms(), $broadcast->noAppSms()] as $sms) {
            if ($sms !== null && ! BroadcastText::fits($sms)) {
                throw new CannotSendBroadcast(__('The message is now longer than :parts SMS. Shorten it, then send.', ['parts' => BroadcastText::MAX_PARTS]));
            }
        }
    }

    /**
     * A Broadcast's SMS as it goes out (K2c): the text staff reviewed, the one for Members without the Mobile App when
     * there is one, and the fills of the blanks either holds. A blank with no fill is refused.
     *
     * @throws CannotSendBroadcast
     */
    public static function sms(Broadcast $broadcast): ?BroadcastSms
    {
        $text = $broadcast->sms();

        if ($text === null) {
            return null;
        }

        $noApp = $broadcast->noAppSms();
        $fills = self::fillsFor(array_map(fn (SmsText $sms): string => $sms->text, array_filter([$text, $noApp])), $broadcast, __('SMS'));

        return new BroadcastSms($text, $noApp, $fills, $broadcast->offer_issue_id);
    }

    /**
     * Staff's push as it would be sent now, or why it cannot be: the Tenant's name may have changed since (slice 9c).
     *
     * @throws CannotSendBroadcast
     */
    public static function composePush(string $title, string $body): PushText
    {
        $push = BroadcastPush::compose($title, $body, BroadcastText::brand());

        if (($refusal = BroadcastPush::refusal($push)) !== null) {
            throw new CannotSendBroadcast($refusal);
        }

        return $push;
    }

    /**
     * A Broadcast's push as it goes out: staff's, leading to the offer if there is one (D15), with the fills of the
     * blanks it holds (K2c). A blank with no fill is refused.
     *
     * @throws CannotSendBroadcast
     */
    public static function push(Broadcast $broadcast, ?Offer $offer): OutgoingPush
    {
        $push = self::composePush((string) $broadcast->push_title, (string) $broadcast->push_body);

        return new OutgoingPush($push, PushLink::to($offer), self::fillsFor([$push->title, $push->body], $broadcast, __('push')), $broadcast->offer_issue_id);
    }

    /**
     * The Broadcast's fills of the blanks the texts hold, or why one cannot be sent.
     *
     * @param  list<string>  $texts
     * @return array<string, Fill>
     *
     * @throws CannotSendBroadcast
     */
    private static function fillsFor(array $texts, Broadcast $broadcast, string $channel): array
    {
        $fills = self::withVoucherName($broadcast, $broadcast->blankFills());
        $used = [];

        foreach ($texts as $text) {
            preg_match_all(TemplateBlank::PATTERN, $text, $matches);

            foreach ($matches[1] as $blank) {
                $used[$blank] = $fills[$blank] ?? throw new CannotSendBroadcast(__('Choose what fills {{:blank}} in the :channel.', ['blank' => $blank, 'channel' => $channel]));
            }
        }

        return $used;
    }

    /**
     * A Follow Up gives no Voucher of its own (K2d), so the Voucher's name is not read from its Offer Issue: it is the
     * Campaign's Voucher's, the same for every Member. Its last day, each copy's own, falls back.
     *
     * @param  array<string, Fill>  $fills
     * @return array<string, Fill>
     */
    private static function withVoucherName(Broadcast $broadcast, array $fills): array
    {
        if ($broadcast->follow_up === null || $broadcast->offer_issue_id !== null) {
            return $fills;
        }

        $voucherId = $broadcast->campaign?->toOffer()?->voucherId;
        $name = $voucherId === null ? null : app(VoucherWallets::class)->voucher($voucherId)['name'] ?? null;

        return array_map(fn (Fill $fill): Fill => $fill->source === FillSource::VoucherName && $name !== null
            ? new Fill(FillSource::Text, $fill->fallback, (string) $name)
            : $fill, $fills);
    }

    /**
     * A Broadcast's WhatsApp as it goes out (K2b): the approved version pinned at its review, with what fills each of
     * its blanks, or why it cannot be sent.
     *
     * @throws CannotSendBroadcast
     */
    public static function whatsapp(Broadcast $broadcast): WhatsappText
    {
        $version = $broadcast->whatsappVersion;
        $template = $broadcast->whatsappTemplate;

        if ($version === null || $template === null || $version->status !== TemplateStatus::Approved) {
            throw new CannotSendBroadcast(__('Choose a WhatsApp template Meta has approved.'));
        }

        $content = $version->content();
        $given = self::withVoucherName($broadcast, $broadcast->blankFills());
        $fills = [];

        foreach ($content->blanks() as $blank) {
            $fill = $given[$blank] ?? null;

            if ($fill === null) {
                throw new CannotSendBroadcast(__('Choose what fills {{:blank}} in the WhatsApp template.', ['blank' => $blank]));
            }

            $fills[$blank] = $fill;
        }

        return new WhatsappText($version->id, $template->meta_name, $template->language, $content, $fills, $broadcast->offer_issue_id);
    }

    /**
     * Refuses an offer that cannot go out now, before anything is sent: an ended Voucher, or points while loyalty is
     * off (slice 13g, D17).
     *
     * @throws CannotSendBroadcast
     */
    public function checkOffer(Offer $offer): void
    {
        try {
            $this->offers->check($offer);
        } catch (CannotGiveOffer $exception) {
            throw new CannotSendBroadcast($exception->getMessage());
        }
    }

    /**
     * @param  list<string>  $memberIds
     * @return int the Offer Issue's ID
     *
     * @throws CannotSendBroadcast
     */
    public function giveOffer(Offer $offer, array $memberIds, IssueSource $source): int
    {
        try {
            return $this->offers->give($offer, $memberIds, $source);
        } catch (CannotGiveOffer $exception) {
            throw new CannotSendBroadcast($exception->getMessage());
        }
    }

    /**
     * Gives an Automation run's offer while a Voucher has copies left, and says whom it left out (ADR-041): those it
     * left out get no message either.
     *
     * @param  list<string>  $memberIds
     * @param  array<string, string>  $occasions  Member ID => the day the Member's copy is for, `Y-m-d`
     * @return array{issue_id: int, skipped: list<string>, capped: int, at_limit: int, not_eligible: int}
     *
     * @throws CannotSendBroadcast
     */
    public function giveOfferUpToCap(Offer $offer, array $memberIds, IssueSource $source, array $occasions = []): array
    {
        try {
            return $this->offers->giveUpToCap($offer, $memberIds, $source, occasions: $occasions);
        } catch (CannotGiveOffer $exception) {
            throw new CannotSendBroadcast($exception->getMessage());
        }
    }

    /**
     * Hands a Broadcast and its Members to the Customer API (ADR-046): one message a channel it names, in the Tenant's
     * channel order as it is now, each Member queued on the first and handed on by each channel that cannot reach
     * them. A push leads to the offer, if there is one (D15). The text is what staff reviewed (slice 10b, D9). Calling
     * it again queues no Member twice.
     *
     * @param  list<string>  $memberIds
     *
     * @throws CannotSendBroadcast
     */
    public function deliver(Broadcast $broadcast, array $memberIds, ?Offer $offer): void
    {
        $this->messages->send($broadcast->id, $this->messagesOf($broadcast, $offer), $memberIds);
    }

    /**
     * Records an Automation run's Broadcast once, as sent, with the message the run kept (K8a), and hands its Members
     * to the Customer API as a Campaign's send. The message is checked before the Broadcast is recorded, so one that
     * cannot be sent records none; one recorded by an earlier try keeps what it was recorded with.
     *
     * @param  list<string>  $memberIds
     *
     * @throws CannotSendBroadcast
     */
    public function sendAutomationMessage(AutomationRun $run, array $memberIds): Broadcast
    {
        $offer = $run->toOffer();
        $broadcast = Broadcast::query()->where('automation_run_id', $run->id)->first();

        if ($broadcast !== null) {
            $this->deliver($broadcast, $memberIds, $offer);

            return $broadcast;
        }

        $now = now();
        $broadcast = new Broadcast([
            ...($run->message ?? throw new LogicException('An Automation run with no message sends nothing.')),
            'automation_run_id' => $run->id,
            // Its Voucher's blanks name the copies the run gave.
            'offer_issue_id' => $run->offer_issue_id,
            'recipients' => count($memberIds),
            'status' => BroadcastStatus::Sent,
            'send_at' => $now,
            'started_at' => $now,
            'sent_at' => $now,
            'finished_at' => $now,
        ]);

        self::checkFits($broadcast);
        $messages = $this->messagesOf($broadcast, $offer);
        $broadcast->save();
        $this->messages->send($broadcast->id, $messages, $memberIds);

        return $broadcast;
    }

    /**
     * The Broadcast's messages, one a channel in the Tenant's channel order, or why one cannot be sent.
     *
     * @return list<BroadcastSms|OutgoingPush|WhatsappText>
     *
     * @throws CannotSendBroadcast
     */
    private function messagesOf(Broadcast $broadcast, ?Offer $offer): array
    {
        $messages = [];

        foreach (MessageChannel::ordered($this->messaging->rules()->channelOrder, $broadcast->channels ?? []) as $channel) {
            $message = match ($channel) {
                MessageChannel::Sms => self::sms($broadcast),
                MessageChannel::Push => self::push($broadcast, $offer),
                MessageChannel::Whatsapp => self::whatsapp($broadcast),
            };

            if ($message !== null) {
                $messages[] = $message;
            }
        }

        return $messages;
    }
}
