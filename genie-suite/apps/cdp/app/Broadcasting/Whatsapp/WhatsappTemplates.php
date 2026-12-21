<?php

namespace App\Broadcasting\Whatsapp;

use App\Changes\CdpChangeLog;
use App\Customer\Changes\ChangeArea;
use App\Messaging\GatewayUnavailable;
use App\Messaging\Whatsapp\TemplateButton;
use App\Messaging\Whatsapp\TemplateContent;
use App\Messaging\Whatsapp\TemplateLanguage;
use App\Messaging\Whatsapp\TemplateSubmission;
use App\Messaging\Whatsapp\WhatsappGateway;
use App\Tenancy\CurrentTenant;
use BackedEnum;
use Throwable;

/**
 * Staff's WhatsApp templates (K2b): saved as a draft, or submitted to Meta, in one step, as the prototype's editor does.
 * A change goes into the latest version while it is a draft, and into a new version once Meta has seen the latest: the
 * approved one keeps sending meanwhile. Nothing changes while Meta reviews. Every save, submission and archive is in
 * the Change Log, under Messaging; Meta's reviews are in the versions.
 */
final readonly class WhatsappTemplates
{
    /** The version's fields staff set, as the Change Log names them. */
    private const array CONTENT = ['category', 'header_type', 'header_text', 'header_image', 'body', 'footer', 'buttons'];

    public function __construct(private CdpChangeLog $log, private WhatsappGateway $gateway) {}

    /**
     * @throws TemplateRefused
     */
    public function create(int $userId, string $name, TemplateLanguage $language, TemplateContent $content, bool $submit): WhatsappTemplate
    {
        self::check($name, $content, $submit, null);

        $template = $this->log->together(function () use ($userId, $name, $language, $content): WhatsappTemplate {
            $template = WhatsappTemplate::query()->create([
                'name' => trim($name),
                'meta_name' => TemplateChecks::metaName($name),
                'language' => $language,
                'created_by' => $userId,
            ]);
            $template->versions()->create(['number' => 1, ...$content->columns(), 'status' => TemplateStatus::Draft, 'saved_by' => $userId]);
            $this->record($userId, 'whatsapp_template.create', $template, [
                'name' => [null, $template->name],
                'language' => [null, $language->value],
                ...self::contentChanges(null, $content),
            ]);

            return $template;
        });

        if ($submit) {
            $this->submit($userId, $template);
        }

        return $template;
    }

    /**
     * Saves staff's change, and submits it when asked. The name and language are fixed once Meta has seen the template.
     *
     * @throws TemplateRefused
     */
    public function change(int $userId, WhatsappTemplate $template, string $name, TemplateLanguage $language, TemplateContent $content, bool $submit): void
    {
        $this->refuseUnlessChangeable($template);

        if ($template->wasSubmitted() && (TemplateChecks::metaName($name) !== $template->meta_name || $language !== $template->language)) {
            throw TemplateRefused::because('name', __('The name and language are fixed once the template is submitted to Meta.'));
        }

        self::check($name, $content, $submit, $template->id);

        $this->log->together(function () use ($userId, $template, $name, $language, $content): void {
            $latest = self::lockLatest($template);
            $before = $latest->content();
            $was = ['name' => $template->name, 'language' => $template->language->value];
            $template->update(['name' => trim($name), 'meta_name' => TemplateChecks::metaName($name), 'language' => $language]);

            if ($latest->status === TemplateStatus::Draft) {
                $latest->update([...$content->columns(), 'saved_by' => $userId]);
            } else {
                $template->versions()->create(['number' => $latest->number + 1, ...$content->columns(), 'status' => TemplateStatus::Draft, 'saved_by' => $userId]);
            }

            $now = ['name' => $template->name, 'language' => $template->language->value];
            $changes = self::contentChanges($before, $content);

            foreach (array_reverse(array_diff_assoc($now, $was), true) as $field => $after) {
                $changes = [$field => [$was[$field], $after], ...$changes];
            }

            if ($changes !== []) {
                $this->record($userId, 'whatsapp_template.update', $template, $changes);
            }
        });

        if ($submit) {
            $this->submit($userId, $template->refresh());
        }
    }

    /**
     * Submits the latest version, a draft, to Meta. When the provider does not take it, it stays a draft.
     *
     * @throws TemplateRefused
     */
    public function submit(int $userId, WhatsappTemplate $template): void
    {
        $this->refuseUnlessChangeable($template);

        if ($template->status() !== TemplateStatus::Draft) {
            throw TemplateRefused::because('template', __('Change the template before submitting it again.'));
        }

        $problems = TemplateChecks::problems($template->name, $template->latest->content(), $template->id);

        if ($problems !== []) {
            throw new TemplateRefused($problems);
        }

        try {
            $this->toMeta($template, $userId);
        } catch (GatewayUnavailable) {
            throw TemplateRefused::because('template', __('Meta could not be reached. The template is saved as a draft: submit it again later.'));
        }
    }

    /**
     * Submits a Beely starter's draft to Meta for the Tenant (HITL 109): Genie's doing, not staff's, so nobody is named
     * and the Change Log has nothing. Only a starter's own first draft goes: one staff have archived or changed is
     * theirs to submit, and one Meta's rules refuse stays a draft.
     *
     * Any failure of the provider's is kept to this template: it is reported, the draft stays as it was, and the next
     * run submits it, so neither the other starters nor a deploy's `whatsapp:provide-starters` stop on it.
     *
     * @return bool whether it went to Meta; false when the provider did not take it, to be tried again
     */
    public function submitStarter(WhatsappTemplate $template): bool
    {
        $latest = $template->latest;

        if ($template->created_by !== null || $template->isArchived() || $latest->status !== TemplateStatus::Draft
            || $latest->number !== 1 || $latest->saved_by !== null
            || TemplateChecks::problems($template->name, $latest->content(), $template->id) !== []) {
            return false;
        }

        try {
            $this->toMeta($template, null);
        } catch (GatewayUnavailable) {
            return false;
        } catch (Throwable $failure) {
            report($failure);

            return false;
        }

        return true;
    }

    public function archive(int $userId, WhatsappTemplate $template): void
    {
        $this->log->together(function () use ($userId, $template): void {
            $template->forceFill(['archived_at' => $template->archived_at ?? now()])->save();

            if ($template->wasChanged('archived_at')) {
                $this->record($userId, 'whatsapp_template.archive', $template, ['status' => ['active', 'archived']]);
            }
        });
    }

    /**
     * Hands the latest version, a draft, to the provider for Meta's review: Waiting until Meta answers. Staff's
     * submission is in the Change Log; Genie's (no user) is not.
     *
     * @throws GatewayUnavailable
     */
    private function toMeta(WhatsappTemplate $template, ?int $userId): void
    {
        $this->log->together(function () use ($userId, $template): void {
            $version = self::lockLatest($template);

            if ($version->status !== TemplateStatus::Draft) {
                return;
            }

            $providerId = $this->gateway->submitTemplate(new TemplateSubmission(
                app(CurrentTenant::class)->id(), $template->meta_name, $template->language, $version->content(),
            ));
            $version->update([
                'status' => TemplateStatus::Waiting,
                'gateway' => $this->gateway->name(),
                'provider_id' => $providerId,
                'submitted_by' => $userId,
                'submitted_at' => now(),
            ]);

            if ($userId !== null) {
                $this->record($userId, 'whatsapp_template.submit', $template, ['status' => [TemplateStatus::Draft->value, TemplateStatus::Waiting->value]]);
            }
        });
    }

    /**
     * The template's latest version, the template's row locked first so that one change to it runs at a time.
     */
    private static function lockLatest(WhatsappTemplate $template): WhatsappTemplateVersion
    {
        WhatsappTemplate::query()->whereKey($template->id)->lockForUpdate()->firstOrFail();

        return $template->versions()->orderByDesc('number')->firstOrFail();
    }

    /**
     * @throws TemplateRefused
     */
    private function refuseUnlessChangeable(WhatsappTemplate $template): void
    {
        if ($template->isArchived()) {
            throw TemplateRefused::because('template', __('That template has been archived.'));
        }

        if ($template->status() === TemplateStatus::Waiting) {
            throw TemplateRefused::because('template', __('Meta is reviewing this template. Change it once the review is done.'));
        }
    }

    /**
     * @throws TemplateRefused
     */
    private static function check(string $name, TemplateContent $content, bool $submit, ?int $except): void
    {
        $problems = $submit ? TemplateChecks::problems($name, $content, $except) : TemplateChecks::name($name, $except);

        if ($problems !== []) {
            throw new TemplateRefused($problems);
        }
    }

    /**
     * What staff changed between two versions' content, by field.
     *
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    private static function contentChanges(?TemplateContent $before, TemplateContent $after): array
    {
        $old = $before === null ? [] : self::loggable($before);
        $changes = [];

        foreach (self::loggable($after) as $field => $value) {
            $previous = $old[$field] ?? null;

            if ($previous !== $value && ! ($before === null && ($value === null || $value === []))) {
                $changes[$field] = [$previous, $value];
            }
        }

        return $changes;
    }

    /**
     * @return array<string, mixed>
     */
    private static function loggable(TemplateContent $content): array
    {
        $columns = array_intersect_key($content->columns(), array_flip(self::CONTENT));
        // Each button as staff read it: its text, and the page or number it opens.
        $columns['buttons'] = array_map(
            fn (TemplateButton $button): string => $button->text.($button->url ?? $button->phone ? ' ('.($button->url ?? $button->phone).')' : ''),
            $content->buttons,
        );

        return array_map(fn (mixed $value): mixed => $value instanceof BackedEnum ? $value->value : $value, $columns);
    }

    /**
     * @param  array<string, array{0: mixed, 1: mixed}>  $changes
     */
    private function record(int $userId, string $action, WhatsappTemplate $template, array $changes): void
    {
        $this->log->record($userId, ChangeArea::Messaging, $action, ['whatsapp_template', $template->id, $template->name], $changes);
    }
}
