<?php

use App\Automations\RewardAutomations;
use App\Campaigns\CampaignSends;
use App\Campaigns\VoucherCarrier;
use App\Campaigns\VoucherCarriers;
use App\Changes\CdpChangeLog;
use App\Changes\CdpRecordNames;
use App\Customer\BusinessDay;
use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLog;
use App\Customer\CustomerDatabase;
use App\Customer\CustomerModel;
use App\Customer\CustomerSearch;
use App\Customer\CustomerSetup;
use App\Customer\Loyalty\ProgrammeTerms;
use App\Customer\Loyalty\ProgrammeTiers;
use App\Customer\Members\MemberDirectory;
use App\Customer\Members\MemberReach;
use App\Customer\Messaging\BroadcastMessages;
use App\Customer\Messaging\Messaged;
use App\Customer\Messaging\MessagingRules;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Messaging\SmsDeliveries;
use App\Customer\Messaging\TestMessage;
use App\Customer\Messaging\TestNotSent;
use App\Customer\Messaging\TestSends;
use App\Customer\Messaging\TooManyTests;
use App\Customer\Moments\MemberMoments;
use App\Customer\Moments\MomentKind;
use App\Customer\Offers\CannotGiveOffer;
use App\Customer\Offers\IssueSource;
use App\Customer\Offers\Offer;
use App\Customer\Offers\OfferKind;
use App\Customer\Offers\Offers;
use App\Customer\Orders\OrderNames;
use App\Customer\PublicHolidays;
use App\Customer\Push\OutgoingPush;
use App\Customer\Push\PushDeliveries;
use App\Customer\Push\PushLink;
use App\Customer\Vouchers\HomeVouchers;
use App\Customer\Vouchers\VoucherWallets;
use App\Customer\Whatsapp\WhatsappReports;
use App\Models\InCdpDatabase;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\Finder\Finder;

/*
| The Customer API's boundary (ADR-025): its code and its database are its own, so it can become an app of its own
| later. The rest of the CDP reaches it only through the read classes slice 8b opens to it.
*/

arch('the Customer API is used only by itself, the providers that register it, and its factories, seeders and tests')
    ->expect('App\Customer')
    ->toOnlyBeUsedIn(['App\Customer', 'App\Providers', 'Database', 'Tests'])
    ->ignoring([
        BusinessDay::class, MemberDirectory::class, ProgrammeTiers::class, ProgrammeTerms::class, SmsDeliveries::class, TestNotSent::class, TooManyTests::class,
        VoucherWallets::class, Offers::class, Offer::class, OfferKind::class, CannotGiveOffer::class, IssueSource::class,
        MessagingSettings::class, MessagingRules::class,
        MemberMoments::class, MomentKind::class,
        PushDeliveries::class, TestSends::class, TestMessage::class,
        BroadcastMessages::class, OutgoingPush::class, PushLink::class,
        WhatsappReports::class,
        Messaged::class,
        OrderNames::class, PublicHolidays::class,
        HomeVouchers::class, CustomerSetup::class, CustomerSearch::class,
        ChangeLog::class, ChangeArea::class,
        MemberReach::class,
    ]);

arch('the rest of the CDP reads Members\' names only through MemberDirectory')
    ->expect(MemberDirectory::class)
    ->toOnlyBeUsedIn(['App\Customer', 'App\Providers', 'App\Segments', 'Database', 'Tests']);

arch('the customer analytics read who a Campaign can reach today only through MemberReach, counts only (CDP v1.1 gaps W6)')
    ->expect(MemberReach::class)
    ->toOnlyBeUsedIn(['App\\Customer', 'App\\Providers', 'App\\Analytics', 'Database', 'Tests']);

arch('the rest of the CDP reads the programme\'s tiers only through ProgrammeTiers: Segments and the customer analytics (slice 12)')
    ->expect(ProgrammeTiers::class)
    ->toOnlyBeUsedIn(['App\Customer', 'App\Providers', 'App\Segments', 'App\Analytics', 'Database', 'Tests']);

arch('the rest of the CDP reads the programme\'s terms only through ProgrammeTerms: the customer analytics (slice 12, D16), Campaign Results (slice 13g, D19) and the top bar\'s notifications')
    ->expect(ProgrammeTerms::class)
    ->toOnlyBeUsedIn(['App\Customer', 'App\Providers', 'App\Analytics', 'App\Campaigns', 'App\Home', 'Database', 'Tests']);

arch('the customer analytics and the Campaign builder name outlets only through OrderNames, in their controllers and Home\'s (HITL 3 group A; K5)')
    ->expect(OrderNames::class)
    ->toOnlyBeUsedIn(['App\Customer', 'App\Providers', 'App\Analytics\Http', 'App\Campaigns\Http', 'App\Home\Http', 'Database', 'Tests']);

arch('Home reads Vouchers\' days (Coming Up, the Calendar) and names (Jump Back In) only through HomeVouchers (HITL 3 group A, A5)')
    ->expect(HomeVouchers::class)
    ->toOnlyBeUsedIn(['App\\Customer', 'App\\Providers', 'App\\Home', 'Database', 'Tests']);

arch('the top bar\'s search reads Members, orders and Vouchers only through CustomerSearch, in Home')
    ->expect(CustomerSearch::class)
    ->toOnlyBeUsedIn(['App\\Customer', 'App\\Providers', 'App\\Home', 'Database', 'Tests']);

arch('Home\'s Setup Guide reads what the Tenant set up in the Customer API only through CustomerSetup (HITL 3 group A, A5)')
    ->expect(CustomerSetup::class)
    ->toOnlyBeUsedIn(['App\\Customer', 'App\\Providers', 'App\\Home', 'Database', 'Tests']);

arch('Broadcasts, Campaigns and Automations hand the Customer API Member IDs and a text only through SmsDeliveries (slice 9, D9)')
    ->expect([SmsDeliveries::class, TestNotSent::class, TooManyTests::class])
    ->toOnlyBeUsedIn(['App\Customer', 'App\Providers', 'App\Broadcasting', 'App\Campaigns', 'App\Automations', 'Database', 'Tests']);

arch('Broadcasts, Campaigns and Automations hand the Customer API a push only through PushDeliveries, and send tests only through TestSends (slice 9c; K2e)')
    ->expect([PushDeliveries::class, TestSends::class, TestMessage::class])
    ->toOnlyBeUsedIn(['App\Customer', 'App\Providers', 'App\Broadcasting', 'App\Campaigns', 'App\Automations', 'Database', 'Tests']);

arch('Campaigns and Automations give an offer to Member IDs only through Offers, and list Vouchers through VoucherWallets (slice 7, D2; slice 10, D9; slice 13g)')
    ->expect([VoucherWallets::class, Offers::class, Offer::class, OfferKind::class, CannotGiveOffer::class, IssueSource::class])
    ->toOnlyBeUsedIn(['App\Customer', 'App\Providers', 'App\Campaigns', 'App\Automations', 'Database', 'Tests']);

arch('Campaigns hand the Customer API a send\'s messages, one a Member, only through BroadcastMessages (ADR-046)')
    ->expect([BroadcastMessages::class, OutgoingPush::class, PushLink::class])
    ->toOnlyBeUsedIn(['App\\Customer', 'App\\Providers', 'App\\Campaigns', 'App\\Automations', 'Database', 'Tests']);

arch('only the fake WhatsApp gateway reports a message\'s fate into the Customer API, as Meta\'s webhook will (K2b)')
    ->expect(WhatsappReports::class)
    ->toOnlyBeUsedIn(['App\\Customer', 'App\\Providers', 'App\\Messaging\\Whatsapp\\FakeWhatsappReport', 'Database', 'Tests']);

arch('Campaigns read whom their sends messaged only through Messaged: the overlap and Follow Up (K2d)')
    ->expect(Messaged::class)
    ->toOnlyBeUsedIn(['App\\Customer', 'App\\Providers', 'App\\Campaigns', 'Database', 'Tests']);

arch('Campaigns read the quiet hours, and Automations read Member Moments, only through their seams (slice 10, D10, D12)')
    ->expect([MessagingSettings::class, MessagingRules::class, MemberMoments::class, MomentKind::class])
    ->toOnlyBeUsedIn(['App\Customer', 'App\Providers', 'App\Campaigns', 'App\Automations', 'Database', 'Tests']);

arch('only the Customer API talks to SMS gateways')
    ->expect(['App\Customer\Messaging\SmsGateway', 'App\Customer\Messaging\SmsGateways'])
    ->toOnlyBeUsedIn(['App\Customer', 'App\Providers', 'Tests']);

arch('Customer API code never queries or opens a transaction on the default connection')
    ->expect('App\Customer')
    ->not->toUse('Illuminate\Support\Facades\DB')
    ->ignoring(CustomerDatabase::class);

test('every model under App\Customer is a CustomerModel, and every other model stays in the CDP\'s database', function () {
    $models = collect((new Finder)->files()->in(dirname(__DIR__, 2).'/app')->name('*.php'))
        ->map(fn (SplFileInfo $file): string => 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname()))
        ->filter(fn (string $class): bool => class_exists($class) && is_subclass_of($class, Model::class) && ! (new ReflectionClass($class))->isAbstract())
        ->values();

    expect($models)->not->toBeEmpty();

    foreach ($models as $model) {
        if (str_starts_with($model, 'App\\Customer\\')) {
            expect(is_subclass_of($model, CustomerModel::class))->toBeTrue("{$model} must extend CustomerModel");
        } else {
            expect(in_array(InCdpDatabase::class, class_uses_recursive($model), true))->toBeTrue("{$model} must use InCdpDatabase");
        }
    }
});

arch('All Members and Vouchers read the CDP\'s Segment memberships only through SegmentMembers (slice 15, D5; a Voucher\'s Who Can Use It)')
    ->expect('App\\Customer')
    ->not->toUse(['App\\Segments\\SegmentMembership', 'App\\Segments\\Segment', 'App\\Segments\\SegmentRun']);

arch('SegmentMembers is read by All Members, and by Vouchers for who can use one')
    ->expect('App\\Segments\\SegmentMembers')
    ->toOnlyBeUsedIn(['App\\Segments', 'App\\Customer\\Members', 'App\\Customer\\Vouchers', 'Tests']);

arch('the CDP\'s own records write the Change Log only through CdpChangeLog, which runs their change inside the log\'s transaction (HITL 64)')
    ->expect(ChangeLog::class)
    ->toOnlyBeUsedIn(['App\\Customer', 'App\\Providers', 'App\\Changes', 'Database', 'Tests']);

arch('Segments, Campaigns, Automations and SMS templates log under the Change Log\'s areas, through CdpChangeLog (HITL 64)')
    ->expect([ChangeArea::class, CdpChangeLog::class])
    ->toOnlyBeUsedIn(['App\\Customer', 'App\\Providers', 'App\\Changes', 'App\\Segments', 'App\\Campaigns', 'App\\Automations', 'App\\Broadcasting', 'Database', 'Tests']);

arch('the Change Log page names the CDP\'s own records only through CdpRecordNames (HITL 64)')
    ->expect(CdpRecordNames::class)
    ->toOnlyBeUsedIn(['App\\Changes', 'App\\Customer\\Changes\\Http', 'Tests']);

arch('Vouchers read the Campaigns and Automations that give them only through VoucherCarriers: their stage, links and Campaigns tab (HITL 104, F5)')
    ->expect('App\\Customer\\Vouchers')
    ->not->toUse(['App\\Campaigns', 'App\\Automations', 'App\\Broadcasting'])
    ->ignoring([VoucherCarriers::class, VoucherCarrier::class]);

arch('Loyalty reads the Automations that reward Members only through RewardAutomations: Related Reward Pages (W11)')
    ->expect('App\\Customer\\Loyalty')
    ->not->toUse(['App\\Campaigns', 'App\\Automations', 'App\\Broadcasting'])
    ->ignoring(RewardAutomations::class);

arch('RewardAutomations is read by Loyalty Rules alone (W11)')
    ->expect(RewardAutomations::class)
    ->toOnlyBeUsedIn(['App\\Customer\\Loyalty\\Http', 'Tests']);

arch('VoucherCarriers is read by the Vouchers module alone (HITL 104, F5)')
    ->expect([VoucherCarriers::class, VoucherCarrier::class])
    ->toOnlyBeUsedIn(['App\\Campaigns', 'App\\Customer\\Vouchers', 'Tests']);

arch('All Members reads a Campaign only through CampaignSends: View N Failed Members (CP-27)')
    ->expect('App\\Customer\\Members')
    ->not->toUse(['App\\Campaigns', 'App\\Automations'])
    ->ignoring(CampaignSends::class);

arch('CampaignSends is read by All Members alone (CP-27)')
    ->expect(CampaignSends::class)
    ->toOnlyBeUsedIn(['App\\Customer\\Members', 'Tests']);
