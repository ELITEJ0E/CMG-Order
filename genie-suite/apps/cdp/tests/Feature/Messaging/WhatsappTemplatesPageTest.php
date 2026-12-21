<?php

use App\Broadcasting\Whatsapp\TemplateStatus;
use App\Broadcasting\Whatsapp\WhatsappTemplate;
use App\Broadcasting\Whatsapp\WhatsappTemplateVersion;
use App\Messaging\GatewayUnavailable;
use App\Messaging\Whatsapp\WhatsappGateway;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Database\Seeders\WhatsappTemplateSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/*
| WhatsApp Templates, Messaging Setup's first tab (CDP prototype v1.1, K4): the list by where each template stands with
| Meta, and the editor that saves a draft or submits one, refused field by field as Meta would.
*/

beforeEach(function () {
    Storage::fake(config('cdp.content.disk'));
    Queue::fake();
    config(['cdp.whatsapp.gateway' => 'fake']);
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
});

/**
 * The editor's fields for a template Meta would take, with what the test changes.
 *
 * @param  array<string, mixed>  $with
 * @return array<string, mixed>
 */
function templateForm(array $with = []): array
{
    return [
        'name' => 'Tea-time offer',
        'language' => 'en',
        'category' => 'marketing',
        'header_type' => 'text',
        'header_text' => 'Tea time',
        'body' => 'Hi {{first_name}}, tea time is better with a treat. *{{voucher_name}}* is waiting.',
        'footer' => 'Hungry House Malaysia',
        'buttons' => [['kind' => 'voucher', 'text' => 'View voucher'], ['kind' => 'optout', 'text' => 'Stop promotions']],
        'examples' => ['first_name' => 'Mei Ling'],
        'submit' => false,
        ...$with,
    ];
}

function onlyTemplate(): WhatsappTemplate
{
    return CurrentTenant::run(3, fn () => WhatsappTemplate::query()->with('latest')->sole());
}

test('the list shows each template where it stands with Meta, who it is from, and its review log', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->seed(WhatsappTemplateSeeder::class);
    // Run again, it adds nothing.
    $this->seed(WhatsappTemplateSeeder::class);

    $this->get('/messaging')->assertRedirect('/messaging/templates');
    $this->get('/messaging/templates')->assertInertia(fn ($page) => $page->component('Messaging/Templates')
        ->has('templates', 14)
        ->has('languages', 3)
        ->where('templates.0.name', 'Almost at the next tier')
        ->where('templates.0.content.header_type', 'none')
        ->where('templates.0.content.buttons', [
            ['kind' => 'url', 'text' => 'See my tier', 'url' => 'https://order.hungryhouse.com.my'],
            ['kind' => 'optout', 'text' => 'Stop promotions'],
        ])
        ->where('templates.1.name', 'Birthday treat')
        ->where('templates.1.status', 'approved')
        ->where('templates.1.from', 'starter')
        ->where('templates.1.content.header_type', 'image')
        ->where('templates.1.content.body', 'Happy birthday, {{first_name}}! {{voucher_name}} is yours this month.')
        ->where('templates.1.content.footer', 'Hungry House Malaysia')
        ->where('templates.1.log.0.kind', 'starter')
        ->where('templates.4.name', 'Flash sale')
        ->where('templates.4.status', 'rejected')
        ->where('templates.4.from', 'tenant')
        ->where('templates.4.rejection', 'Too promotional for a Utility template. Choose Marketing and submit again.')
        ->where('templates.4.log.0.kind', 'rejected')
        ->where('templates.4.log.1.kind', 'submitted')
        ->where('templates.12.name', 'Weekend deal')
        ->where('templates.12.status', 'waiting')
        ->where('templates.12.content.buttons.0.url', 'https://order.hungryhouse.com.my')
        ->where('templates.13.name', 'Welcome')
        ->where('templates.13.content.body', 'Welcome to Hungry House, {{first_name}}! Here is {{voucher_name}} for your next visit.'));

    Storage::disk(config('cdp.content.disk'))->assertExists('whatsapp/3/seeded-brand.png');
});

test('a draft saves with only its name; the list says so', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/messaging/templates/create')->assertInertia(fn ($page) => $page->component('Messaging/Template')
        ->where('template', null)
        ->where('limits.body', 1024)
        ->where('buttonTexts.optout', 'Stop promotions'));

    $this->post('/messaging/templates', templateForm(['body' => '', 'buttons' => []]))
        ->assertRedirect('/messaging/templates')
        ->assertSessionHas('toast.message', 'Draft Tea-time offer saved; not submitted to Meta yet');

    expect(onlyTemplate()->latest->status)->toBe(TemplateStatus::Draft)
        ->and(onlyTemplate()->latest->body)->toBe('');
});

test('a submission Meta would refuse is refused field by field, and nothing is saved', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->from('/messaging/templates/create')->post('/messaging/templates', templateForm([
        'submit' => true,
        'body' => '{{first_name}}, hello',
        'buttons' => [['kind' => 'url', 'text' => 'Order now', 'url' => 'http://order.example.com']],
    ]))->assertRedirect('/messaging/templates/create')->assertSessionHasErrors([
        'body' => 'Meta rejects messages that start with a field. Add text before it.',
        'buttons.0' => 'Add a web address starting with https://',
    ]);

    expect(CurrentTenant::run(3, fn () => WhatsappTemplate::query()->count()))->toBe(0);
});

test('a submitted template waits for Meta and opens read only; once approved, a change is submitted beside it', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/messaging/templates', templateForm(['submit' => true]))
        ->assertSessionHas('toast.message', 'Tea-time offer submitted to Meta for review (usually within 24 hours)');
    $template = onlyTemplate();

    $this->get("/messaging/templates/{$template->id}")->assertInertia(fn ($page) => $page->component('Messaging/Template')
        ->where('template.status', 'waiting')
        ->where('template.wasSubmitted', true)
        ->where('template.log.0.kind', 'submitted'));
    $this->put("/messaging/templates/{$template->id}", templateForm(['footer' => 'Hungry House']))
        ->assertSessionHasErrors(['template' => 'Meta is reviewing this template. Change it once the review is done.']);

    CurrentTenant::run(3, fn () => $template->latest->update(['status' => TemplateStatus::Approved, 'reviewed_at' => now()]));

    $this->put("/messaging/templates/{$template->id}", templateForm(['name' => 'Tea time offer!', 'language' => 'ms']))
        ->assertSessionHasErrors(['name' => 'The name and language are fixed once the template is submitted to Meta.']);
    $this->put("/messaging/templates/{$template->id}", templateForm(['footer' => 'Hungry House', 'submit' => true]))
        ->assertRedirect('/messaging/templates')
        ->assertSessionHas('toast.message', 'Changes to Tea-time offer submitted to Meta; Campaigns keep sending the approved version until review finishes');

    expect(CurrentTenant::run(3, fn () => WhatsappTemplateVersion::query()->orderBy('number')->pluck('status')->map->value->all()))
        ->toBe(['approved', 'waiting']);
});

test('an image header is uploaded with the template, kept on a later save, and a refused upload is not kept', function () {
    signInToTenant($this->tenant, ['marketer']);
    $disk = Storage::disk(config('cdp.content.disk'));

    $this->post('/messaging/templates', templateForm([
        'header_type' => 'image', 'header_text' => null, 'header_image_file' => UploadedFile::fake()->image('logo.png', 800, 418),
    ]))->assertSessionHasNoErrors();
    $template = onlyTemplate();
    $image = $template->latest->header_image;

    expect($image)->toStartWith('whatsapp/3/')->toEndWith('.png');
    $disk->assertExists($image);
    $this->get("/messaging/templates/{$template->id}")->assertInertia(fn ($page) => $page->where('template.content.header_image', $image)
        ->where('template.content.header_image_url', $disk->url($image)));

    $this->post("/messaging/templates/{$template->id}", templateForm(['_method' => 'put', 'header_type' => 'image', 'keep_image' => true, 'footer' => 'HH']))
        ->assertSessionHasNoErrors();
    expect(onlyTemplate()->latest->header_image)->toBe($image);

    // A submission refused for its body leaves the new upload behind.
    $this->post("/messaging/templates/{$template->id}", templateForm([
        '_method' => 'put', 'header_type' => 'image', 'header_image_file' => UploadedFile::fake()->image('new.jpg', 800, 418), 'submit' => true, 'body' => 'Hi {{first_name}}',
    ]))->assertSessionHasErrors('body');
    expect($disk->files('whatsapp/3'))->toBe([$image]);

    $this->post('/messaging/templates', templateForm(['name' => 'Gif', 'header_type' => 'image', 'header_image_file' => UploadedFile::fake()->create('logo.gif', 10, 'image/gif')]))
        ->assertSessionHasErrors(['header_image_file' => 'Use a PNG or JPG image.']);
});

test('when Meta cannot be reached, the draft is saved and the editor goes on with it', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->mock(WhatsappGateway::class, function ($gateway): void {
        $gateway->shouldReceive('name')->andReturn('down');
        $gateway->shouldReceive('submitTemplate')->andThrow(new GatewayUnavailable('Connection refused.'));
    });

    $response = $this->post('/messaging/templates', templateForm(['submit' => true]));
    $template = onlyTemplate();

    $response->assertRedirect("/messaging/templates/{$template->id}")
        ->assertSessionHasErrors(['template' => 'Meta could not be reached. The template is saved as a draft: submit it again later.']);
    expect($template->latest->status)->toBe(TemplateStatus::Draft);
});

test('only staff who manage Campaigns open the templates, and another Tenant\'s is not found', function () {
    $other = Tenant::factory()->create(['id' => 4]);
    $staff = User::factory()->for($other)->create();
    $theirs = CurrentTenant::run(4, fn () => WhatsappTemplate::query()->create(['name' => 'Theirs', 'meta_name' => 'theirs', 'language' => 'en', 'created_by' => $staff->id]));

    signInToTenant($this->tenant, ['analyst']);
    $this->get('/messaging/templates')->assertForbidden();
    $this->post('/messaging/templates', templateForm())->assertForbidden();

    signInToTenant($this->tenant, ['marketer']);
    $this->get("/messaging/templates/{$theirs->id}")->assertNotFound();
});
