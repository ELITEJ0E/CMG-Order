<?php

namespace App\Broadcasting\Whatsapp;

use App\Messaging\Whatsapp\ButtonKind;
use App\Messaging\Whatsapp\HeaderType;
use App\Messaging\Whatsapp\TemplateButton;
use App\Messaging\Whatsapp\TemplateCategory;
use App\Messaging\Whatsapp\TemplateContent;

/**
 * Beely's starter WhatsApp templates (HITL 109, CP-41): the 12 every Tenant is given, one for each goal and trigger
 * and the message-only one, as CDP prototype v1.1 has them (`campaigns-data.js` TEMPLATES with `src: 'Beely starter'`,
 * drawn as `wa-model.js` `fromSample` draws them: a Marketing template in English, the brand in its footer, a View
 * voucher button where the template names one, else a link, and Stop promotions). The goal and trigger pre-fills and
 * Follow Up find a starter by its Meta name (`campaignBuilder.ts`, `automationBuilder.ts`, `FollowUpMessage`). The case
 * is v1.1's id; the text is Meta's, so it is not translated.
 */
enum StarterTemplate: string
{
    case TeaTime = 'tea';
    case WeMissYou = 'miss';
    case ComeBackSoon = 'second';
    case NewOnTheMenu = 'newitem';
    case Reminder = 'reminder';
    case Welcome = 'welcome';
    case BirthdayTreat = 'birthday';
    case PointsExpiring = 'pointsexp';
    case AlmostAtTheNextTier = 'tiernear';
    case NewTier = 'tierup';
    case FestiveGreetings = 'festive';
    case MessageOnly = 'plain';

    public function title(): string
    {
        return match ($this) {
            self::TeaTime => 'Tea-time offer',
            self::WeMissYou => 'We miss you',
            self::ComeBackSoon => 'Come back soon',
            self::NewOnTheMenu => 'New on the menu',
            self::Reminder => 'Reminder',
            self::Welcome => 'Welcome',
            self::BirthdayTreat => 'Birthday treat',
            self::PointsExpiring => 'Points expiring',
            self::AlmostAtTheNextTier => 'Almost at the next tier',
            self::NewTier => 'New tier',
            self::FestiveGreetings => 'Festive greetings',
            self::MessageOnly => 'No voucher: come by soon',
        };
    }

    /** Meta's name for it, by which the Tenant's copy is found. */
    public function metaName(): string
    {
        return TemplateChecks::metaName($this->title());
    }

    /**
     * What it says for a Tenant. v1.1 heads four of them with the brand's image and links its other buttons to the
     * brand's site; the CDP holds neither for a Tenant, so without them those starters have no header and no link
     * (deviations.md, call W13).
     *
     * @param  string  $brand  the Tenant's name, which the Welcome and Festive greetings texts say
     * @param  string|null  $footer  the brand's line under the text; the brand when not given
     * @param  string|null  $image  a header image's path on the template images disk
     * @param  string|null  $website  the page the buttons that are not View voucher open
     */
    public function content(string $brand, ?string $footer = null, ?string $image = null, ?string $website = null): TemplateContent
    {
        $footer ??= $brand;
        $button = $this->button();
        $buttons = match (true) {
            $button === 'View voucher' => [new TemplateButton(ButtonKind::Voucher, $button)],
            $website !== null => [new TemplateButton(ButtonKind::Url, $button, $website)],
            default => [],
        };
        $imaged = $image !== null && in_array($this, [self::TeaTime, self::NewOnTheMenu, self::BirthdayTreat, self::FestiveGreetings], true);

        return new TemplateContent(
            TemplateCategory::Marketing,
            $this->body($brand),
            $imaged ? HeaderType::Image : HeaderType::None,
            headerImage: $imaged ? $image : null,
            footer: mb_strlen($footer) <= TemplateChecks::FOOTER_MAX ? $footer : null,
            buttons: [...$buttons, new TemplateButton(ButtonKind::OptOut, ButtonKind::OptOut->defaultText())],
        );
    }

    private function body(string $brand): string
    {
        return match ($this) {
            self::TeaTime => 'Hi {{first_name}}, tea time is better with a treat. {{voucher_name}} is waiting for you at {{last_outlet}}, 3pm to 5pm.',
            self::WeMissYou => 'Hi {{first_name}}, it has been a while since your last visit to {{last_outlet}}. Here is {{voucher_name}} to welcome you back.',
            self::ComeBackSoon => 'Hi {{first_name}}, thanks for your first order with us. Here is {{voucher_name}} for your next visit.',
            self::NewOnTheMenu => 'Hi {{first_name}}, something new just landed at {{last_outlet}}. Try it with {{voucher_name}}.',
            self::Reminder => 'Hi {{first_name}}, a quick reminder: {{voucher_name}} is still in your wallet. Use it before it ends.',
            self::Welcome => "Welcome to {$brand}, {{first_name}}! Here is {{voucher_name}} for your next visit.",
            self::BirthdayTreat => 'Happy birthday, {{first_name}}! {{voucher_name}} is yours this month.',
            self::PointsExpiring => 'Hi {{first_name}}, your {{points}} points expire on {{expiry_date}}. Use them on your next order at {{last_outlet}}.',
            self::AlmostAtTheNextTier => 'Hi {{first_name}}, you are only {{to_next_tier}} away from {{next_tier}}. {{voucher_name}} will help you get there.',
            self::NewTier => 'Congratulations, {{first_name}}! You are now {{tier}}. Here is {{voucher_name}} to celebrate.',
            self::FestiveGreetings => "Hi {{first_name}}, {{occasion}} greetings from all of us at {$brand}! Celebrate with {{voucher_name}} at {{last_outlet}}.",
            self::MessageOnly => 'Hi {{first_name}}, it is a good week to visit {{last_outlet}}. See what is on the menu and come by soon.',
        };
    }

    private function button(): string
    {
        return match ($this) {
            self::PointsExpiring => 'See my points',
            self::AlmostAtTheNextTier => 'See my tier',
            self::NewTier => 'See my perks',
            self::MessageOnly => 'See the menu',
            default => 'View voucher',
        };
    }
}
