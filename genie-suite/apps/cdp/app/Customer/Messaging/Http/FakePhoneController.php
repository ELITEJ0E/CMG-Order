<?php

namespace App\Customer\Messaging\Http;

use App\Customer\Members\MalaysianPhone;
use App\Customer\Messaging\FakeSmsGateway;
use App\Customer\Push\FakePushGateway;
use App\Customer\Push\PushDevice;
use App\Messaging\FakePhone;
use App\Messaging\Whatsapp\FakeWhatsappGateway;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The dev-only Fake phone (slice 9, D14): what each fake gateway took for the current Tenant, a tab per channel. The
 * pushes by device (slice 9c), the SMS and the WhatsApp messages (K2b) by phone. Each list is newest first: the device
 * or phone with the latest message on top, and its latest message first. It takes no replies, as STOP is not handled
 * (slice 9b). A device's token can be rejected here, as when the app is uninstalled, to see the device set inactive and
 * the SMS fallback (D11).
 */
final class FakePhoneController
{
    public function __construct(private readonly CurrentTenant $tenant) {}

    public function index(): Response
    {
        abort_unless(FakePhone::available(), 404);

        return Inertia::render('Dev/FakePhone', [
            'devices' => FakePhone::push() ? $this->devices(app(FakePushGateway::class)) : null,
            'sms' => FakePhone::sms() ? $this->conversations(app(FakeSmsGateway::class)->all()) : null,
            'whatsapp' => FakePhone::whatsapp() ? $this->conversations(app(FakeWhatsappGateway::class)->all()) : null,
        ]);
    }

    public function reject(Request $request): RedirectResponse
    {
        abort_unless(FakePhone::push(), 404);
        $request->validate(['token' => ['required', 'string', 'max:4096']]);

        app(FakePushGateway::class)->reject($request->string('token')->value());

        return to_route('dev.fake-phone')->with('status', __('The next push to this device comes back rejected.'));
    }

    /**
     * The Tenant's messages by phone.
     *
     * @param  list<array{id: string, tenantId: int, phone: string, text: string, at: string}>  $messages  newest first
     * @return list<array{phone: string, messages: list<array{id: string, text: string, at: string}>}>
     */
    private function conversations(array $messages): array
    {
        return $this->newestFirst(collect($messages)->filter(fn (array $message): bool => $message['tenantId'] === $this->tenant->id()))
            ->groupBy('phone')
            ->map(fn (Collection $messages, string $phone): array => [
                'phone' => $phone,
                'messages' => $messages->map(fn (array $message): array => [
                    'id' => $message['id'],
                    'text' => $message['text'],
                    'at' => $message['at'],
                ])->values()->all(),
            ])
            ->values()->all();
    }

    /**
     * Each device the fake push gateway took a push for, named by the Member signed in on it now.
     *
     * @return list<array{token: string, platform: string, member: string|null, rejected: bool, pushes: list<array{id: string, title: string, body: string, opens: string|null, at: string}>}>
     */
    private function devices(FakePushGateway $gateway): array
    {
        $pushes = $this->newestFirst(collect($gateway->all())->filter(fn (array $push): bool => $push['tenantId'] === $this->tenant->id()));
        $members = PushDevice::query()->with('member')->whereIn('token', $pushes->pluck('token')->unique()->all())->get()
            ->mapWithKeys(fn (PushDevice $device): array => [$device->token => $device->member === null ? null : MalaysianPhone::e164($device->member->phone)]);
        $rejected = $gateway->rejected();

        return $pushes->groupBy('token')->map(fn (Collection $pushes, string $token): array => [
            'token' => $token,
            'platform' => $pushes->first()['platform'],
            'member' => $members[$token] ?? null,
            'rejected' => in_array($token, $rejected, true),
            'pushes' => $pushes->map(fn (array $push): array => [
                'id' => $push['id'],
                'title' => $push['title'],
                'body' => $push['body'],
                'opens' => $push['data']['genie_open'] ?? null,
                'at' => $push['at'],
            ])->values()->all(),
        ])->values()->all();
    }

    /**
     * Newest first. The gateways keep them so already; sorting says so here, and a stable sort keeps a batch sent in
     * the same second in the order it was kept. Grouping a newest-first list then puts the latest phone or device first.
     *
     * @param  Collection<int, array{at: string}>  $messages
     * @return Collection<int, array{at: string}>
     */
    private function newestFirst(Collection $messages): Collection
    {
        return $messages->values()->sortByDesc(fn (array $message): int => strtotime($message['at']))->values();
    }
}
