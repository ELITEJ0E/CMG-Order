<?php

use App\Broadcasting\Whatsapp\TemplateRefused;
use App\Broadcasting\Whatsapp\TemplateReviews;
use App\Broadcasting\Whatsapp\TemplateStatus;
use App\Broadcasting\Whatsapp\WhatsappTemplate;
use App\Broadcasting\Whatsapp\WhatsappTemplates;
use App\Broadcasting\Whatsapp\WhatsappTemplateVersion;
use App\Customer\Changes\ChangeLogEntry;
use App\Messaging\GatewayUnavailable;
use App\Messaging\Whatsapp\ButtonKind;
use App\Messaging\Whatsapp\FakeMetaReview;
use App\Messaging\Whatsapp\FakeWhatsappGateway;
use App\Messaging\Whatsapp\HeaderType;
use App\Messaging\Whatsapp\TemplateButton;
use App\Messaging\Whatsapp\TemplateCategory;
use App\Messaging\Whatsapp\TemplateContent;
use App\Messaging\Whatsapp\TemplateLanguage;
use App\Messaging\Whatsapp\TemplateSubmission;
use App\Messaging\Whatsapp\WhatsappGateway;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/*
| WhatsApp templates (prototype v1.1, K2b): written once, reviewed by Meta, sent in their latest approved version, so a
| change in review never stops a Campaign.
*/

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->staff = User::factory()->for($this->tenant)->create();
});

function teaTimeTemplate(string $body = 'Hi {{first_name}}, tea time is better with a treat. *{{voucher_name}}* is waiting until {{voucher_expiry}}.', TemplateCategory $category = TemplateCategory::Marketing): TemplateContent
{
    return new TemplateContent($category, $body, HeaderType::Text, 'Tea time', footer: 'Hungry House Malaysia', buttons: [
        new TemplateButton(ButtonKind::Voucher, 'View voucher'),
        new TemplateButton(ButtonKind::OptOut, 'Stop promotions'),
    ], examples: ['first_name' => 'Mei Ling']);
}

/**
 * @return list<array{field: string, message: string}> why it was refused, or none
 */
function refusal(Closure $save): array
{
    try {
        CurrentTenant::run(3, $save);
    } catch (TemplateRefused $refused) {
        return $refused->problems;
    }

    return [];
}

function templates(): WhatsappTemplates
{
    return app(WhatsappTemplates::class);
}

/**
 * @return list<array{0: int, 1: string}> each version's number and status
 */
function versionsOf(WhatsappTemplate $template): array
{
    return CurrentTenant::run(3, fn () => WhatsappTemplateVersion::query()->where('whatsapp_template_id', $template->id)->orderBy('number')->get()
        ->map(fn (WhatsappTemplateVersion $version): array => [$version->number, $version->status->value])->all());
}

test('a draft needs only its name, and no other of the Tenant\'s templates may have it as Meta reads names', function () {
    $draft = CurrentTenant::run(3, fn () => templates()->create($this->staff->id, 'Tea-time offer', TemplateLanguage::English, teaTimeTemplate('{{first_name}}'), submit: false));

    expect($draft->meta_name)->toBe('tea_time_offer')
        ->and(versionsOf($draft))->toBe([[1, 'draft']])
        ->and(refusal(fn () => templates()->create($this->staff->id, '  tea time OFFER ', TemplateLanguage::Malay, teaTimeTemplate(), submit: false)))
        ->toBe([['field' => 'name', 'message' => 'Another template already has this name.']])
        ->and(refusal(fn () => templates()->create($this->staff->id, ' ', TemplateLanguage::English, teaTimeTemplate(), submit: false)))
        ->toBe([['field' => 'name', 'message' => 'Add a template name.']])
        ->and(refusal(fn () => templates()->create($this->staff->id, '!!!', TemplateLanguage::English, teaTimeTemplate(), submit: false)))
        ->toBe([['field' => 'name', 'message' => 'Use letters or numbers in the name.']]);

    CurrentTenant::run(3, fn () => templates()->archive($this->staff->id, $draft));

    expect(refusal(fn () => templates()->create($this->staff->id, 'Tea-time offer', TemplateLanguage::English, teaTimeTemplate(), submit: false)))->toBe([]);
});

test('Meta\'s rules keep a template from being submitted, each naming its field', function () {
    $content = new TemplateContent(
        TemplateCategory::Utility,
        '{{first_name}}{{voucher_name}}, 50% off with {{discount}} today. {{tier}}',
        HeaderType::Text,
        'Hi {{first_name}} at {{last_outlet}}',
        footer: 'For {{first_name}}',
        buttons: [
            new TemplateButton(ButtonKind::Url, 'Order now', url: 'http://order.example.com'),
            new TemplateButton(ButtonKind::Call, 'Call us right now, please do', phone: '123'),
            new TemplateButton(ButtonKind::Voucher, ''),
            new TemplateButton(ButtonKind::OptOut, 'Stop promotions'),
        ],
    );

    expect(collect(refusal(fn () => templates()->create($this->staff->id, 'Flash sale', TemplateLanguage::English, $content, submit: true)))->map(fn (array $problem): string => $problem['field'].': '.$problem['message'])->all())
        ->toBe([
            'body: {{discount}} is not a supported field. Use the field buttons above the message.',
            'body: Meta rejects messages that start with a field. Add text before it.',
            'body: Add text between two fields.',
            'header: A header can hold one field at most.',
            'footer: A footer cannot contain personalisation fields.',
            'buttons: A template can have 3 buttons at most.',
            'buttons.0: Add a web address starting with https://',
            'buttons.1: Keep button text to 25 characters.',
            'buttons.1: Add a phone number, e.g. +60 3 2345 6789.',
            'buttons.2: Add the button text.',
            'category: This reads as a promotion. Meta rejects promotions filed as Utility; choose Marketing.',
        ])
        ->and(refusal(fn () => templates()->create($this->staff->id, 'Long', TemplateLanguage::English, teaTimeTemplate(str_repeat('a', 1020).' {{first_name}}.'), submit: true)))
        ->toBe([['field' => 'body', 'message' => 'Keep the message to 1,024 characters.']])
        ->and(refusal(fn () => templates()->create($this->staff->id, 'Ends', TemplateLanguage::English, teaTimeTemplate('See you, {{first_name}}'), submit: true)))
        ->toBe([['field' => 'body', 'message' => 'Meta rejects messages that end with a field. Add text or punctuation after it.']])
        ->and(CurrentTenant::run(3, fn () => WhatsappTemplate::query()->count()))->toBe(0);
});

test('a submitted template waits for Meta, which approves it; Meta is shown an example for each blank', function () {
    Queue::fake();
    $template = CurrentTenant::run(3, fn () => templates()->create($this->staff->id, 'Tea-time offer', TemplateLanguage::English, teaTimeTemplate(), submit: true));
    $version = CurrentTenant::run(3, fn () => $template->latest()->first());

    expect($version->status)->toBe(TemplateStatus::Waiting)
        ->and($version->gateway)->toBe('fake')
        ->and($version->submitted_by)->toBe($this->staff->id)
        ->and($version->examples)->toBe(['first_name' => 'Mei Ling', 'voucher_name' => 'Free Fries with any meal', 'voucher_expiry' => '30 Nov'])
        ->and(CurrentTenant::run(3, fn () => $template->sendable()->first()))->toBeNull();

    Queue::assertPushed(FakeMetaReview::class, fn (FakeMetaReview $review): bool => $review->providerId === $version->provider_id && $review->status === TemplateStatus::Approved);
    app(TemplateReviews::class)->apply('fake', $version->provider_id, TemplateStatus::Approved);

    expect(versionsOf($template))->toBe([[1, 'approved']])
        ->and(CurrentTenant::run(3, fn () => $template->sendable()->first()->id))->toBe($version->id)
        ->and(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->orderBy('id')->pluck('action')->all()))->toBe(['whatsapp_template.create', 'whatsapp_template.submit']);
});

test('a change to an approved template is a new version: the approved one keeps sending while Meta reviews it, and nothing changes meanwhile', function () {
    $template = CurrentTenant::run(3, fn () => templates()->create($this->staff->id, 'Tea-time offer', TemplateLanguage::English, teaTimeTemplate(), submit: true));
    $approved = CurrentTenant::run(3, fn () => $template->sendable()->first());
    expect($approved->status)->toBe(TemplateStatus::Approved);

    Queue::fake();
    CurrentTenant::run(3, fn () => templates()->change($this->staff->id, $template->refresh(), 'Tea-time offer', TemplateLanguage::English, teaTimeTemplate('Hi {{first_name}}, tea time with *{{voucher_name}}*, until {{voucher_expiry}}.'), submit: true));

    expect(versionsOf($template))->toBe([[1, 'approved'], [2, 'waiting']])
        ->and(CurrentTenant::run(3, fn () => $template->sendable()->first()->id))->toBe($approved->id)
        ->and(refusal(fn () => templates()->change($this->staff->id, $template->refresh(), 'Tea-time offer', TemplateLanguage::English, teaTimeTemplate(), submit: false)))
        ->toBe([['field' => 'template', 'message' => 'Meta is reviewing this template. Change it once the review is done.']])
        // The change logged is the text's alone.
        ->and(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->where('action', 'whatsapp_template.update')->sole()->details))
        ->toEqual([['field' => 'body', 'before' => teaTimeTemplate()->body, 'after' => 'Hi {{first_name}}, tea time with *{{voucher_name}}*, until {{voucher_expiry}}.']]);

    $waiting = CurrentTenant::run(3, fn () => $template->latest()->first());
    app(TemplateReviews::class)->apply('fake', $waiting->provider_id, TemplateStatus::Approved);

    expect(CurrentTenant::run(3, fn () => $template->sendable()->first()->id))->toBe($waiting->id)
        ->and(refusal(fn () => templates()->change($this->staff->id, $template->refresh(), 'Tea offer', TemplateLanguage::English, teaTimeTemplate(), submit: false)))
        ->toBe([['field' => 'name', 'message' => 'The name and language are fixed once the template is submitted to Meta.']])
        ->and(refusal(fn () => templates()->change($this->staff->id, $template->refresh(), 'Tea-time offer', TemplateLanguage::Malay, teaTimeTemplate(), submit: false)))
        ->toBe([['field' => 'name', 'message' => 'The name and language are fixed once the template is submitted to Meta.']]);
});

test('Meta rejects a template with its reason; staff change it as a new version, and a judged version never changes', function () {
    $template = CurrentTenant::run(3, fn () => templates()->create($this->staff->id, 'Weekend deal', TemplateLanguage::English, teaTimeTemplate('This weekend only, {{first_name}}: a treat #reject.'), submit: true));
    $rejected = CurrentTenant::run(3, fn () => $template->latest()->first());

    expect($rejected->status)->toBe(TemplateStatus::Rejected)
        ->and($rejected->rejection)->toBe(FakeWhatsappGateway::REJECTION)
        ->and(CurrentTenant::run(3, fn () => $template->sendable()->first()))->toBeNull()
        ->and(refusal(fn () => templates()->submit($this->staff->id, $template->refresh())))
        ->toBe([['field' => 'template', 'message' => 'Change the template before submitting it again.']]);

    CurrentTenant::run(3, fn () => templates()->change($this->staff->id, $template->refresh(), 'Weekend deal', TemplateLanguage::English, teaTimeTemplate('This weekend only, {{first_name}}: a treat.'), submit: false));
    expect(versionsOf($template))->toBe([[1, 'rejected'], [2, 'draft']]);

    // Saving a draft again changes the draft itself.
    CurrentTenant::run(3, fn () => templates()->change($this->staff->id, $template->refresh(), 'Weekend deal', TemplateLanguage::English, teaTimeTemplate('This weekend only, {{first_name}}: a treat for you.'), submit: true));
    expect(versionsOf($template))->toBe([[1, 'rejected'], [2, 'approved']])
        ->and(fn () => CurrentTenant::run(3, fn () => DB::transaction(fn () => $rejected->refresh()->update(['body' => 'Changed afterwards.']))))->toThrow(QueryException::class, 'never changes once it is submitted')
        ->and(fn () => CurrentTenant::run(3, fn () => DB::transaction(fn () => $rejected->refresh()->update(['status' => TemplateStatus::Approved]))))->toThrow(QueryException::class, 'is final')
        ->and(fn () => CurrentTenant::run(3, fn () => DB::transaction(fn () => $rejected->refresh()->delete())))->toThrow(QueryException::class, 'never deleted');
});

test('when the provider cannot be reached the template stays a draft, and a review that comes again changes nothing', function () {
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

    expect(refusal(fn () => templates()->create($this->staff->id, 'Tea-time offer', TemplateLanguage::English, teaTimeTemplate(), submit: true)))
        ->toBe([['field' => 'template', 'message' => 'Meta could not be reached. The template is saved as a draft: submit it again later.']]);
    $template = CurrentTenant::run(3, fn () => WhatsappTemplate::query()->sole());
    expect(versionsOf($template))->toBe([[1, 'draft']]);

    app()->forgetInstance(WhatsappGateway::class);
    Queue::fake();
    CurrentTenant::run(3, fn () => app(WhatsappTemplates::class)->submit($this->staff->id, $template->refresh()));
    $version = CurrentTenant::run(3, fn () => $template->latest()->first());

    expect(app(TemplateReviews::class)->apply('fake', $version->provider_id, TemplateStatus::Rejected, 'Too promotional.'))->toBeTrue()
        ->and(app(TemplateReviews::class)->apply('fake', $version->provider_id, TemplateStatus::Approved))->toBeTrue()
        ->and(app(TemplateReviews::class)->apply('fake', 'unknown', TemplateStatus::Approved))->toBeFalse()
        ->and(versionsOf($template))->toBe([[1, 'rejected']])
        ->and(CurrentTenant::run(3, fn () => $version->refresh()->rejection))->toBe('Too promotional.');
});
