<?php

namespace App\Campaigns\Builder;

use App\Broadcasting\BroadcastPush;
use App\Broadcasting\BroadcastText;
use App\Broadcasting\Whatsapp\WhatsappTemplate;
use App\Customer\Offers\CannotGiveOffer;
use App\Customer\Offers\Offer;
use App\Customer\Offers\Offers;
use App\Messaging\FillSource;
use App\Messaging\MessageChannel;
use App\Messaging\Whatsapp\ButtonKind;
use App\Messaging\Whatsapp\TemplateBlank;
use App\Messaging\Whatsapp\TemplateCategory;
use Genie\Auth\Access\Entitlement;
use Illuminate\Support\Facades\Gate;

/**
 * What a plan's offer and message still need (`campaign-builder.html` `errs()`, the Offer and Message steps), for a
 * Campaign (PlanCheck) and an Automation (AutomationPlanCheck) alike: a Voucher that can go out, which needs the
 * Mobile App; the channels; and each one's text, with what fills the blanks they hold.
 */
final readonly class MessageCheck
{
    public function __construct(private Offers $offers) {}

    /**
     * @param  callable(string, string): void  $add  by field, the first word on a field wins
     */
    public function problems(PlanMessage $message, callable $add): void
    {
        if ($message->voucherId !== null) {
            $this->offerGoesOut($message->voucherId, $add);
        }

        $this->message($message, $add);
    }

    /**
     * Whether the Voucher can be given: the Tenant has the Mobile App, and the Voucher can go out now.
     *
     * @param  callable(string, string): void  $add
     */
    public function offerGoesOut(int $voucherId, callable $add): void
    {
        if (! Gate::allows(Entitlement::MobileApp->value)) {
            $add('voucher_id', __('Vouchers need the mobile app, which your organisation does not have.'));

            return;
        }

        try {
            $this->offers->check(Offer::voucher($voucherId));
        } catch (CannotGiveOffer $exception) {
            $add('voucher_id', $exception->getMessage());
        }
    }

    /**
     * The channels and each one's text, and what fills the blanks they hold.
     *
     * @param  callable(string, string): void  $add
     */
    private function message(PlanMessage $message, callable $add): void
    {
        if ($message->channels === []) {
            $add('channels', __('Choose how members get it.'));

            return;
        }

        if ($message->sends(MessageChannel::Push) && ! Gate::allows(Entitlement::MobileApp->value)) {
            $add('channels', __('Push needs the mobile app. Choose another channel.'));
        }

        $blanks = array_keys($message->fills);
        $texts = [];

        if ($message->sends(MessageChannel::Whatsapp)) {
            $template = $message->whatsappTemplateId === null ? null : WhatsappTemplate::query()->active()->with('sendable')->find($message->whatsappTemplateId);
            $content = $template?->sendable?->content();

            if ($content === null || $content->category !== TemplateCategory::Marketing) {
                $add('whatsapp_template_id', __('Choose an approved WhatsApp template.'));
            } else {
                $texts[] = implode(' ', array_filter([$content->headerText, $content->body]));

                $voucherButton = array_filter($content->buttons, fn ($button): bool => $button->kind === ButtonKind::Voucher) !== [];

                if ($voucherButton && $message->voucherId === null) {
                    $add('voucher_id', __('The WhatsApp template has a View voucher button, so choose a voucher.'));
                }
            }
        }

        if ($message->sends(MessageChannel::Sms)) {
            if ($message->smsBody === null) {
                $add('sms_body', __('Add the SMS text.'));
            } elseif (($problem = BroadcastText::problem($message->smsBody, $blanks)) !== null) {
                $add('sms_body', $problem);
            } else {
                $texts[] = $message->smsBody;
            }

            // Members without the Mobile App have no Wallet, so a send with a Voucher texts them their own (K2c).
            if ($message->voucherId !== null) {
                if ($message->noAppBody === null) {
                    $add('no_app_body', __('Add the SMS text for members without the Mobile App.'));
                } elseif (($problem = BroadcastText::problem($message->noAppBody, $blanks)) !== null) {
                    $add('no_app_body', $problem);
                } else {
                    $texts[] = $message->noAppBody;
                }
            }
        }

        if ($message->sends(MessageChannel::Push)) {
            if ($message->pushTitle === null || $message->pushBody === null) {
                $add($message->pushTitle === null ? 'push_title' : 'push_body', __('Add the push text.'));
            } else {
                foreach (BroadcastPush::problems($message->pushTitle, $message->pushBody, $blanks) as $field => $problem) {
                    $add($field, $problem);
                }

                $texts[] = $message->pushTitle.' '.$message->pushBody;
            }
        }

        foreach (array_unique(array_merge(...array_map(TemplateBlank::in(...), $texts ?: ['']))) as $blank) {
            $fill = $message->fills[$blank] ?? null;
            $label = TemplateBlank::tryFrom($blank)?->label() ?? $blank;

            if ($fill === null) {
                $add("fills.{$blank}", __('Choose what fills {{:blank}}.', ['blank' => $blank]));
            } elseif ($fill->source === FillSource::Text && trim((string) $fill->text) === '') {
                $add("fills.{$blank}", __('Add the text for :label.', ['label' => mb_strtolower($label)]));
            } elseif ($fill->source !== FillSource::Text && trim($fill->fallback) === '') {
                $add("fills.{$blank}", __('Add what members with no :label see.', ['label' => mb_strtolower($label)]));
            }
        }
    }
}
