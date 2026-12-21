<?php

namespace App\Customer\Members;

use App\Broadcasting\Broadcast;
use App\Customer\Messaging\SmsDelivery;
use App\Customer\Orders\PosOrder;
use App\Customer\Push\PushDelivery;
use App\Customer\Push\PushDevice;
use App\Customer\Whatsapp\WhatsappDelivery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * A Member's data for a PDPA access request (slice 4's D5): their profile, consent history, phones with the app, delivery addresses, POS orders (voided ones too), the
 * messages Campaigns and Automations sent them, and the audit trail. Each export is audited, after the data is read, so the file does not list itself.
 * The profile shows none of the history (HITL 12), so this file is where staff find it (HITL 50).
 */
final class ExportMember
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Member $member, User $by): array
    {
        $member->load(['tenant', 'consents', 'pushDevices', 'addresses', 'orders', 'audits.user']);

        $export = [
            'exported_at' => now()->toIso8601String(),
            'tenant' => $member->tenant->name,
            'member' => [
                'id' => $member->id,
                'phone' => MalaysianPhone::e164($member->phone),
                'first_name' => $member->first_name,
                'last_name' => $member->last_name,
                'email' => $member->email,
                'birthday' => $member->birthday?->toDateString(),
                'gender' => $member->gender?->value,
                'join_source' => $member->join_source->value,
                'joined_outlet_id' => $member->joined_outlet_id,
                'joined_at' => $member->created_at->toIso8601String(),
                'updated_at' => $member->updated_at->toIso8601String(),
            ],
            'consent_history' => $member->consents->map(fn (MemberConsent $consent): array => [
                'channel' => $consent->channel->value,
                'granted' => $consent->granted,
                'source' => $consent->source->value,
                'outlet_id' => $consent->outlet_id,
                'pos_staff_id' => $consent->pos_staff_id,
                'user_id' => $consent->user_id,
                'request_via' => $consent->request_via?->value,
                'recorded_at' => $consent->recorded_at->toIso8601String(),
            ])->all(),
            // The phones the app registered for push (slice 9c), without their tokens, which only the provider can read.
            'push_devices' => $member->pushDevices->map(fn (PushDevice $device): array => [
                'platform' => $device->platform->value,
                'last_active_at' => $device->last_active_at->toIso8601String(),
                'inactive_at' => $device->inactive_at?->toIso8601String(),
                'inactive_reason' => $device->inactive_reason?->value,
            ])->all(),
            // The delivery addresses they keep in the app (HITL 11).
            'addresses' => $member->addresses->map(fn (MemberAddress $address): array => [
                ...$address->toRecord(),
                'created_at' => $address->created_at->toIso8601String(),
                'updated_at' => $address->updated_at->toIso8601String(),
            ])->all(),
            'orders' => $member->orders->map(fn (PosOrder $order): array => [
                'pos_order_id' => $order->pos_order_id,
                'outlet_id' => $order->outlet_id,
                'business_date' => $order->business_date->toDateString(),
                'completed_at' => $order->completed_at->toIso8601String(),
                'channel' => $order->channel,
                'order_type' => $order->order_type,
                'collected' => $order->collected,
                'currency' => $order->currency,
                'captured_offline' => $order->captured_offline,
                'voided_at' => $order->voided_at?->toIso8601String(),
            ])->all(),
            'messages' => $this->messages($member),
            'audit_trail' => $member->audits->map(fn (MemberAudit $audit): array => [
                'action' => $audit->action->value,
                'changes' => $audit->changes,
                // Null for the Member's own edits in the app or mini program, which name no staff (slice 13c, R5).
                'by' => $audit->user?->name,
                'recorded_at' => $audit->recorded_at->toIso8601String(),
            ])->all(),
        ];

        MemberAudit::query()->create([
            'member_id' => $member->id,
            'user_id' => $by->id,
            'action' => AuditAction::Exported,
            'recorded_at' => now(),
        ]);

        return $export;
    }

    /**
     * Every WhatsApp, SMS and push a Campaign or Automation sent the Member, oldest first, with what came of it. Staff tests
     * are not the Member's: they have no Broadcast. A WhatsApp's text is the template's, as approved: the Member's own
     * values in it are not kept.
     *
     * @return list<array<string, mixed>>
     */
    private function messages(Member $member): array
    {
        $fromABroadcast = fn (Builder $message) => $message->whereNotNull('broadcast_id');

        $sms = SmsDelivery::query()->with('message')->where('member_id', $member->id)->whereHas('message', $fromABroadcast)->get()
            ->map(fn (SmsDelivery $delivery): array => [
                'broadcast_id' => $delivery->message->broadcast_id,
                'channel' => 'sms',
                'title' => null,
                'text' => $delivery->message->text,
                'status' => $delivery->status->value,
                'skip_reason' => $delivery->skip_reason?->value,
                'failure' => $delivery->failure,
                'fallback_sms' => false,
                'queued_at' => $delivery->queued_at,
                'sent_at' => $delivery->sent_at,
                'delivered_at' => $delivery->delivered_at,
            ]);
        $push = PushDelivery::query()->with('message')->where('member_id', $member->id)->whereHas('message', $fromABroadcast)->get()
            ->map(fn (PushDelivery $delivery): array => [
                'broadcast_id' => $delivery->message->broadcast_id,
                'channel' => 'push',
                'title' => $delivery->message->title,
                'text' => $delivery->message->body,
                'status' => $delivery->status->value,
                'skip_reason' => $delivery->skip_reason?->value,
                'failure' => $delivery->failure,
                'fallback_sms' => $delivery->fallback_sms,
                'queued_at' => $delivery->queued_at,
                'sent_at' => $delivery->sent_at,
                'delivered_at' => null,
            ]);
        $whatsapp = WhatsappDelivery::query()->with('message')->where('member_id', $member->id)->whereHas('message', $fromABroadcast)->get()
            ->map(fn (WhatsappDelivery $delivery): array => [
                'broadcast_id' => $delivery->message->broadcast_id,
                'channel' => 'whatsapp',
                'title' => $delivery->message->templateContent()->headerText,
                'text' => $delivery->message->templateContent()->body,
                'status' => $delivery->status->value,
                'skip_reason' => $delivery->skip_reason?->value,
                'failure' => $delivery->failure,
                'fallback_sms' => false,
                'queued_at' => $delivery->queued_at,
                'sent_at' => $delivery->sent_at,
                'delivered_at' => $delivery->delivered_at,
            ]);
        $messages = $sms->concat($push)->concat($whatsapp)->sortBy(fn (array $message): int => ($message['sent_at'] ?? $message['queued_at'])->getTimestamp())->values();

        // Broadcasts live in the app's database, the deliveries in the customer one, so the senders are a second read.
        $broadcasts = Broadcast::query()
            ->with(['campaign:id,name', 'automationRun.automation:id,name'])
            ->whereKey($messages->pluck('broadcast_id')->unique()->values())
            ->get()
            ->keyBy('id');
        $at = fn (?Carbon $time): ?string => $time?->toIso8601String();

        return $messages->map(function (array $message) use ($broadcasts, $at): array {
            $broadcast = $broadcasts->get($message['broadcast_id']);
            [$from, $name] = match (true) {
                $broadcast?->campaign !== null => ['campaign', $broadcast->campaign->name],
                $broadcast?->automationRun?->automation !== null => ['automation', $broadcast->automationRun->automation->name],
                default => [null, null],
            };

            return [
                'channel' => $message['channel'],
                'from' => $from,
                'from_name' => $name,
                'title' => $message['title'],
                'text' => $message['text'],
                'status' => $message['status'],
                'skip_reason' => $message['skip_reason'],
                'failure' => $message['failure'],
                'fallback_sms' => $message['fallback_sms'],
                'queued_at' => $at($message['queued_at']),
                'sent_at' => $at($message['sent_at']),
                'delivered_at' => $at($message['delivered_at']),
            ];
        })->all();
    }
}
