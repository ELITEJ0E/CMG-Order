<?php

use App\Broadcasting\Whatsapp\StarterTemplate;
use App\Broadcasting\Whatsapp\StarterTemplates;
use App\Broadcasting\Whatsapp\TemplateChecks;
use App\Broadcasting\Whatsapp\TemplateStatus;
use App\Broadcasting\Whatsapp\TemplateViews;
use App\Broadcasting\Whatsapp\WhatsappTemplate;
use App\Broadcasting\Whatsapp\WhatsappTemplates;
use App\Customer\Changes\ChangeLogEntry;
use App\Messaging\GatewayUnavailable;
use App\Messaging\Whatsapp\FakeMetaReview;
use App\Messaging\Whatsapp\TemplateLanguage;
use App\Messaging\Whatsapp\TemplateSubmission;
use App\Messaging\Whatsapp\WhatsappGateway;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeKeycloak;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;

/*
| Beely's starter WhatsApp templates (HITL 109, CP-41): every Tenant is given v1.1's 12, submitted to Meta on its own
| WhatsApp account through the gateway, and the goal and trigger pre-fills and Follow Up start from them once approved.
*/

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
});

/**
 * The Tenant's templates: Meta name => [status, from Beely].
 *
 * @return array<string, array{0: string, 1: bool}>
 */
function startersOf(int $tenantId): array
{
    return CurrentTenant::run($tenantId, fn (): array => WhatsappTemplate::query()->active()->with('latest')->orderBy('id')->get()
        ->mapWithKeys(fn (WhatsappTemplate $template): array => [$template->meta_name => [$template->status()->value, $template->created_by === null]])->all());
}

function gatewayDown(): void
{
    app()->instance(WhatsappGateway::class, new class implements WhatsappGateway
    {
        public function name(): string
        {
            return 'down';
        }

        public function ratePerMessage(): string
        {
            return '38';
        }

        public function dailyLimit(int $tenantId): int
        {
            return 10000;
        }

        public function submitTemplate(TemplateSubmission $submission): string
        {
            throw new GatewayUnavailable('Connection refused.');
        }

        public function send(int $tenantId, array $messages): array
        {
            throw new GatewayUnavailable('Connection refused.');
        }
    });
}

test('the library is v1.1\'s 12 starters, each one Meta\'s rules pass, with the brand in the Welcome, the festive greeting and the footer', function () {
    expect(array_map(fn (StarterTemplate $starter): string => $starter->title(), StarterTemplate::cases()))->toBe([
        'Tea-time offer', 'We miss you', 'Come back soon', 'New on the menu', 'Reminder', 'Welcome', 'Birthday treat',
        'Points expiring', 'Almost at the next tier', 'New tier', 'Festive greetings', 'No voucher: come by soon',
    ])->and(StarterTemplate::MessageOnly->metaName())->toBe('no_voucher_come_by_soon');

    foreach (StarterTemplate::cases() as $starter) {
        expect(TemplateChecks::content($starter->content('Kopi Corner')))->toBe([])
            ->and(TemplateChecks::content($starter->content('Kopi Corner', image: 'whatsapp/4/brand.png', website: 'https://kopi.example.my')))->toBe([]);
    }

    $welcome = StarterTemplate::Welcome->content('Kopi Corner');
    expect($welcome->body)->toBe('Welcome to Kopi Corner, {{first_name}}! Here is {{voucher_name}} for your next visit.')
        ->and($welcome->footer)->toBe('Kopi Corner')
        ->and(array_map(fn ($button): array => $button->toArray(), $welcome->buttons))->toBe([['kind' => 'voucher', 'text' => 'View voucher'], ['kind' => 'optout', 'text' => 'Stop promotions']])
        ->and(StarterTemplate::FestiveGreetings->content('Kopi Corner')->body)->toContain('greetings from all of us at Kopi Corner!');

    // Without the brand's site and image, a link button and the image header are left out; with them, they are v1.1's.
    $plain = StarterTemplate::MessageOnly->content('Kopi Corner');
    $linked = StarterTemplate::MessageOnly->content('Kopi Corner', image: 'whatsapp/4/brand.png', website: 'https://kopi.example.my');
    expect(array_map(fn ($button): string => $button->text, $plain->buttons))->toBe(['Stop promotions'])
        ->and($linked->buttons[0]->toArray())->toBe(['kind' => 'url', 'text' => 'See the menu', 'url' => 'https://kopi.example.my'])
        ->and($linked->headerImage)->toBeNull()
        ->and(StarterTemplate::TeaTime->content('Kopi Corner', image: 'whatsapp/4/brand.png')->headerImage)->toBe('whatsapp/4/brand.png')
        ->and(StarterTemplate::TeaTime->content('Kopi Corner')->headerType->value)->toBe('none');
});

test('a Tenant new to the CDP is given the 12 starters at its first sign-in, submitted to Meta, which approves them', function () {
    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77, tenantName: 'Nasi Co'))->assertRedirect('/');

    $starters = startersOf(77);
    expect(array_keys($starters))->toBe(array_map(fn (StarterTemplate $starter): string => $starter->metaName(), StarterTemplate::cases()))
        ->and(array_values(array_unique(array_map(fn (array $one): string => $one[0].($one[1] ? ' from Beely' : ''), $starters))))->toBe(['approved from Beely']);

    CurrentTenant::run(77, function () {
        $welcome = WhatsappTemplate::query()->where('meta_name', 'welcome')->with(['latest', 'sendable'])->sole();
        expect($welcome->latest->body)->toStartWith('Welcome to Nasi Co,')
            ->and($welcome->latest->gateway)->toBe('fake')
            ->and($welcome->latest->submitted_by)->toBeNull()
            ->and(ChangeLogEntry::query()->count())->toBe(0);

        // The list says it is Beely's, approved by Meta as a starter; the builders can send it.
        $row = collect(app(TemplateViews::class)->list())->firstWhere('metaName', 'welcome');
        expect([$row['from'], $row['status'], $row['log'][0]['kind'], count($row['log'])])->toBe(['starter', 'approved', 'starter', 1])
            ->and(collect(app(TemplateViews::class)->forCampaigns())->where('sendable', true)->pluck('metaName')->sort()->values()->all())
            ->toBe(collect(StarterTemplate::cases())->map(fn (StarterTemplate $starter): string => $starter->metaName())->sort()->values()->all());
    });

    // A second sign-in, or the deploy's run, gives nothing more.
    $this->artisan('whatsapp:provide-starters')->assertSuccessful();
    expect(startersOf(77))->toHaveCount(12);
});

test('until Meta approves a starter the builders cannot send it, and a draft the provider did not take goes on the next run', function () {
    gatewayDown();
    expect(app(StarterTemplates::class)->provide(3))->toBe(['added' => 12, 'submitted' => 0])
        ->and(array_unique(array_column(startersOf(3), 0)))->toBe(['draft'])
        // A draft is not offered to a Campaign at all.
        ->and(CurrentTenant::run(3, fn () => app(TemplateViews::class)->forCampaigns()))->toBe([]);

    app()->forgetInstance(WhatsappGateway::class);
    Queue::fake();
    expect(app(StarterTemplates::class)->provide(3))->toBe(['added' => 0, 'submitted' => 12])
        ->and(array_unique(array_column(startersOf(3), 0)))->toBe(['waiting']);
    Queue::assertPushed(FakeMetaReview::class, 12);

    // Waiting: listed, so staff see why, but not sendable, so no pre-fill picks it.
    expect(collect(CurrentTenant::run(3, fn () => app(TemplateViews::class)->forCampaigns()))->pluck('sendable')->unique()->all())->toBe([false])
        ->and(app(StarterTemplates::class)->provide(3))->toBe(['added' => 0, 'submitted' => 0]);
});

test('a starter staff archived, changed or wrote themselves is theirs: never given again, nor submitted for them', function () {
    $staff = User::factory()->for($this->tenant)->create();
    gatewayDown();
    app(StarterTemplates::class)->provide(3);
    app()->forgetInstance(WhatsappGateway::class);
    Queue::fake();

    CurrentTenant::run(3, function () use ($staff) {
        $templates = app(WhatsappTemplates::class);
        $templates->archive($staff->id, WhatsappTemplate::query()->where('meta_name', 'reminder')->sole());
        $welcome = WhatsappTemplate::query()->where('meta_name', 'welcome')->with('latest')->sole();
        $templates->change($staff->id, $welcome, 'Welcome', TemplateLanguage::English, StarterTemplate::Welcome->content('Hungry House', footer: 'Hungry House Malaysia'), submit: false);
    });

    expect(app(StarterTemplates::class)->provide(3))->toBe(['added' => 0, 'submitted' => 10]);
    $starters = startersOf(3);
    expect($starters)->not->toHaveKey('reminder')
        ->and($starters['welcome'])->toBe(['draft', true])
        ->and($starters['we_miss_you'])->toBe(['waiting', true]);

    // A Tenant that already wrote one by a starter's name keeps its own.
    Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    $kopi = User::factory()->create(['tenant_id' => 4]);
    CurrentTenant::run(4, fn () => app(WhatsappTemplates::class)->create($kopi->id, 'We miss you', TemplateLanguage::English, StarterTemplate::WeMissYou->content('Kopi Corner'), submit: false));

    expect(app(StarterTemplates::class)->provide(4)['added'])->toBe(11)
        ->and(startersOf(4)['we_miss_you'])->toBe(['draft', false]);
});

test('every goal and trigger pre-fill names a starter by its Meta name, as v1.1 maps them', function () {
    $metaNames = array_map(fn (StarterTemplate $starter): string => $starter->metaName(), StarterTemplate::cases());
    $named = function (string $file): array {
        preg_match_all("/template: '([a-z_]+)'/", (string) file_get_contents(resource_path("js/{$file}")), $matches);

        return $matches[1];
    };

    // The announcement's Opening hours is the Tenant's own template in v1.1, not a starter.
    expect(array_values(array_diff($named('campaignBuilder.ts'), $metaNames)))->toBe(['opening_hours'])
        ->and(array_values(array_diff($named('automationBuilder.ts'), $metaNames)))->toBe([])
        ->and(array_unique([...$named('campaignBuilder.ts'), ...$named('automationBuilder.ts')]))->toContain(
            'we_miss_you', 'come_back_soon', 'reminder', 'tea_time_offer', 'new_on_the_menu', 'festive_greetings',
            'welcome', 'birthday_treat', 'points_expiring', 'almost_at_the_next_tier', 'new_tier',
        );
});

test('the deploy\'s run gives every Tenant its starters', function () {
    Tenant::factory()->create(['id' => 4, 'name' => 'Kopi Corner']);
    Queue::fake();

    $this->artisan('whatsapp:provide-starters')->expectsOutputToContain('Starter templates for 2 Tenants: 24 added, 24 submitted to Meta.')->assertSuccessful();
    $this->artisan('whatsapp:provide-starters', ['--tenant' => 4])->expectsOutputToContain('Starter templates for 1 Tenant: 0 added, 0 submitted to Meta.')->assertSuccessful();

    expect(startersOf(3))->toHaveCount(12)->and(startersOf(4)['welcome'])->toBe([TemplateStatus::Waiting->value, true]);
});

test('any other failure of the provider\'s stops only that starter: it is reported, stays a draft, and the deploy\'s run succeeds', function () {
    Exceptions::fake();
    Queue::fake();
    $real = app(WhatsappGateway::class);
    app()->instance(WhatsappGateway::class, new class($real) implements WhatsappGateway
    {
        public function __construct(private WhatsappGateway $real) {}

        public function name(): string
        {
            return $this->real->name();
        }

        public function ratePerMessage(): string
        {
            return $this->real->ratePerMessage();
        }

        public function dailyLimit(int $tenantId): int
        {
            return $this->real->dailyLimit($tenantId);
        }

        public function submitTemplate(TemplateSubmission $submission): string
        {
            if ($submission->name === 'welcome') {
                throw new RuntimeException('The provider answered 500.');
            }

            return $this->real->submitTemplate($submission);
        }

        public function send(int $tenantId, array $messages): array
        {
            return $this->real->send($tenantId, $messages);
        }
    });

    $this->artisan('whatsapp:provide-starters')->expectsOutputToContain('Starter templates for 1 Tenant: 12 added, 11 submitted to Meta.')->assertSuccessful();

    expect(startersOf(3)['welcome'])->toBe([TemplateStatus::Draft->value, true])
        ->and(collect(startersOf(3))->except('welcome')->pluck(0)->unique()->all())->toBe([TemplateStatus::Waiting->value]);
    Exceptions::assertReported(fn (RuntimeException $failure): bool => $failure->getMessage() === 'The provider answered 500.');

    // The next run, with the provider well, submits it.
    app()->instance(WhatsappGateway::class, $real);
    expect(app(StarterTemplates::class)->provide(3))->toBe(['added' => 0, 'submitted' => 1]);
});
