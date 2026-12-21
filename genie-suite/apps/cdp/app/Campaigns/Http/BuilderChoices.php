<?php

namespace App\Campaigns\Http;

use App\Broadcasting\BroadcastPush;
use App\Broadcasting\Http\Composer;
use App\Broadcasting\Whatsapp\TemplateViews;
use App\Customer\BusinessDay;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Messaging\SmsDeliveries;
use App\Customer\Messaging\TestSends;
use App\Messaging\MessageChannel;
use App\Messaging\Whatsapp\WhatsappGateway;
use Genie\Auth\Access\Entitlement;
use Illuminate\Support\Facades\Gate;
use LogicException;

/**
 * What the Campaign builder (K5) and its automation mode (K8b) both offer on their Who, Offer and Message steps: the
 * Vouchers, WhatsApp templates and their blanks, the outlets, the Tenant's Channel Order and Messaging Rules, the SMS
 * composer, each channel's rate, push, the Test Phones, and the Malaysian day.
 */
final readonly class BuilderChoices
{
    public function __construct(private MessagingSettings $messaging, private OfferProps $offers, private TemplateViews $templates) {}

    /**
     * @return array<string, mixed>
     */
    public function props(?int $voucherId): array
    {
        $rules = $this->messaging->rules();

        return [
            'vouchers' => $this->offers->vouchers($voucherId),
            'templates' => $this->templates->forCampaigns(),
            'blanks' => TemplateViews::blanks(),
            'outlets' => fn (): array => app(CampaignOutlets::class)->all(),
            'channelOrder' => array_map(fn (MessageChannel $channel): string => $channel->value, $rules->channelOrder),
            'rules' => ['quietFrom' => $rules->quietFrom, 'quietUntil' => $rules->quietUntil, 'capMessages' => $rules->capMessages, 'capDays' => $rules->capDays],
            'composer' => Composer::props(),
            'rates' => self::rates(),
            'push' => ['available' => Gate::allows(Entitlement::MobileApp->value), 'titleLimit' => BroadcastPush::TITLE_LIMIT, 'bodyLimit' => BroadcastPush::BODY_LIMIT],
            'testPhones' => app(TestSends::class)->phones(),
            'today' => BusinessDay::today()->toDateString(),
            'can' => CampaignsController::can(),
        ];
    }

    /**
     * What a message costs on each paid channel, in sen, as the channel cards show it: WhatsApp a delivered message, SMS
     * a part; null where the gateway has no rate.
     *
     * @return array{whatsapp: float|null, sms: float|null}
     */
    public static function rates(): array
    {
        try {
            $whatsapp = (float) app(WhatsappGateway::class)->ratePerMessage();
        } catch (LogicException) {
            $whatsapp = null;
        }

        return ['whatsapp' => $whatsapp, 'sms' => app(SmsDeliveries::class)->ratePerPart()];
    }
}
