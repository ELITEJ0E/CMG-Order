<?php

namespace App\Broadcasting\Whatsapp;

use App\Customer\BusinessDay;
use App\Messaging\Whatsapp\TemplateBlank;
use App\Messaging\Whatsapp\TemplateCategory;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * WhatsApp templates as the WhatsApp Templates tab and the template's editor show them (CDP prototype v1.1
 * `whatsapp-templates.html`, `whatsapp-template.html`, K4): each template's latest version, where it stands with Meta,
 * who it is from (a Beely starter, which comes approved, or the Tenant's own) and its review log, newest first, read
 * from its versions. Templates are few, so the list holds them all, each with what its peek shows.
 */
final readonly class TemplateViews
{
    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $templates = WhatsappTemplate::query()->active()->with(['latest', 'sendable', 'versions'])->orderBy('name')->get();
        $names = self::userNames($templates);

        return $templates->map(fn (WhatsappTemplate $template): array => $this->row($template, $names))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function editor(WhatsappTemplate $template): array
    {
        $template->load(['latest', 'sendable', 'versions']);
        $names = self::userNames(collect([$template]));

        return [...$this->row($template, $names), 'wasSubmitted' => $template->wasSubmitted()];
    }

    /**
     * The Marketing templates a Campaign's message can use (K5): the version it would send, Meta's approved one, or
     * for a template Meta has not approved, its latest, listed so staff see why it cannot be chosen.
     *
     * @return list<array{id: int, name: string, metaName: string, from: string, sendable: bool, status: string, content: array<string, mixed>}>
     */
    public function forCampaigns(): array
    {
        return WhatsappTemplate::query()->active()->with(['latest', 'sendable'])->orderBy('name')->get()
            ->map(function (WhatsappTemplate $template): ?array {
                $version = $template->sendable ?? $template->latest;

                if ($version === null || $version->category !== TemplateCategory::Marketing || $version->status === TemplateStatus::Draft) {
                    return null;
                }

                return [
                    'id' => $template->id,
                    'name' => $template->name,
                    'metaName' => $template->meta_name,
                    'from' => $template->created_by === null ? 'starter' : 'tenant',
                    'sendable' => $template->sendable !== null,
                    'status' => $template->status()->value,
                    'content' => [
                        'header_type' => $version->header_type->value,
                        'header_text' => $version->header_text,
                        'header_image_url' => TemplateImages::url($version->header_image),
                        'body' => $version->body,
                        'footer' => $version->footer,
                        'buttons' => $version->buttons,
                    ],
                ];
            })
            ->filter()->values()->all();
    }

    /**
     * The blanks a template may hold, with the example Meta is shown for each, in the field buttons' order.
     *
     * @return list<array{key: string, label: string, example: string}>
     */
    public static function blanks(): array
    {
        return array_map(
            fn (TemplateBlank $blank): array => ['key' => $blank->value, 'label' => __($blank->label()), 'example' => $blank->example()],
            TemplateBlank::cases(),
        );
    }

    /**
     * @param  array<int, string>  $names
     * @return array<string, mixed>
     */
    private function row(WhatsappTemplate $template, array $names): array
    {
        $latest = $template->latest;
        $status = $latest->status;

        return [
            'id' => $template->id,
            'name' => $template->name,
            'metaName' => $template->meta_name,
            'language' => $template->language->value,
            'category' => $latest->category->value,
            'status' => $status->value,
            'from' => $template->created_by === null ? 'starter' : 'tenant',
            'updatedOn' => self::day($latest->reviewed_at ?? $latest->submitted_at ?? $latest->updated_at),
            // While Meta reviews a change to an approved template, Campaigns keep sending the approved version.
            'live' => $status !== TemplateStatus::Approved && $template->sendable !== null,
            'rejection' => $status === TemplateStatus::Rejected ? $latest->rejection : null,
            'content' => [
                'header_type' => $latest->header_type->value,
                'header_text' => $latest->header_text,
                'header_image' => $latest->header_image,
                'header_image_url' => TemplateImages::url($latest->header_image),
                'body' => $latest->body,
                'footer' => $latest->footer,
                'buttons' => $latest->buttons,
                'examples' => $latest->examples,
            ],
            'log' => self::log($template, $names),
        ];
    }

    /**
     * The template's review log, newest first: each version's submission and Meta's review, a starter's approval, and
     * the latest version while it is a draft.
     *
     * @param  array<int, string>  $names
     * @return list<array{kind: string, on: string, by: string|null, category: string, note: string|null}>
     */
    private static function log(WhatsappTemplate $template, array $names): array
    {
        $events = [];

        foreach ($template->versions->sortByDesc('number') as $version) {
            $category = $version->category->value;

            if ($version->status === TemplateStatus::Draft) {
                if ($version->number === $template->latest->number) {
                    $events[] = ['kind' => 'draft', 'on' => self::day($version->updated_at), 'by' => $names[$version->saved_by] ?? null, 'category' => $category, 'note' => null];
                }

                continue;
            }

            // A Beely starter Meta approved: submitted for the Tenant by Genie (StarterTemplates), or, in dev data,
            // approved before it was theirs.
            $starter = $template->created_by === null && $version->submitted_by === null && $version->status === TemplateStatus::Approved;

            if ($version->submitted_at === null || $starter) {
                $events[] = ['kind' => 'starter', 'on' => self::day($version->reviewed_at ?? $version->created_at), 'by' => null, 'category' => $category, 'note' => null];

                continue;
            }

            if ($version->reviewed_at !== null) {
                $events[] = [
                    'kind' => $version->status === TemplateStatus::Approved ? 'approved' : 'rejected',
                    'on' => self::day($version->reviewed_at),
                    'by' => null,
                    'category' => $category,
                    'note' => $version->status === TemplateStatus::Rejected ? $version->rejection : null,
                ];
            }

            $events[] = [
                'kind' => $version->number > 1 ? 'resubmitted' : 'submitted',
                'on' => self::day($version->submitted_at),
                'by' => $names[$version->submitted_by] ?? null,
                'category' => $category,
                'note' => null,
            ];
        }

        return $events;
    }

    /**
     * @param  Collection<int, WhatsappTemplate>  $templates
     * @return array<int, string>
     */
    private static function userNames(Collection $templates): array
    {
        $ids = $templates->flatMap(fn (WhatsappTemplate $template) => $template->versions->flatMap(fn (WhatsappTemplateVersion $version): array => [$version->saved_by, $version->submitted_by]))
            ->filter()->unique()->values()->all();

        /** @var array<int, string> */
        return $ids === [] ? [] : User::query()->whereKey($ids)->pluck('name', 'id')->all();
    }

    private static function day(Carbon $at): string
    {
        return BusinessDay::on($at)->toDateString();
    }
}
