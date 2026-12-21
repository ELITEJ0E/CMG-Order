<?php

namespace App\Broadcasting\Http;

use App\Broadcasting\Whatsapp\TemplateChecks;
use App\Broadcasting\Whatsapp\TemplateImages;
use App\Broadcasting\Whatsapp\TemplateRefused;
use App\Broadcasting\Whatsapp\TemplateStatus;
use App\Broadcasting\Whatsapp\TemplateViews;
use App\Broadcasting\Whatsapp\WhatsappTemplate;
use App\Broadcasting\Whatsapp\WhatsappTemplates;
use App\Messaging\Whatsapp\ButtonKind;
use App\Messaging\Whatsapp\TemplateLanguage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * WhatsApp Templates, Messaging Setup's first tab (CDP prototype v1.1 `whatsapp-templates.html` and
 * `whatsapp-template.html`, K4), for staff with `campaigns.manage`: every template and where it stands with Meta, and
 * the editor that saves one as a draft or submits it. Meta's checks refuse a submission field by field, as the
 * editor's own copy of them does; while Meta reviews, the template opens read only.
 */
final class WhatsappTemplatesController
{
    public function index(TemplateViews $views): Response
    {
        return Inertia::render('Messaging/Templates', ['templates' => $views->list(), 'blanks' => TemplateViews::blanks(), 'languages' => self::languages()]);
    }

    public function create(): Response
    {
        return Inertia::render('Messaging/Template', ['template' => null, ...self::editorProps()]);
    }

    public function edit(WhatsappTemplate $template, TemplateViews $views): Response
    {
        abort_if($template->isArchived(), 404);

        return Inertia::render('Messaging/Template', ['template' => $views->editor($template), ...self::editorProps()]);
    }

    public function store(SaveWhatsappTemplateRequest $request, WhatsappTemplates $templates, TemplateImages $images): RedirectResponse
    {
        [$image, $stored] = self::image($request, $images, null);

        try {
            $template = $templates->create(self::userId($request), $request->templateName(), $request->language(), $request->content($image), $request->submits());
        } catch (TemplateRefused $refused) {
            // Meta could not be reached: the draft is saved, so the editor goes on with it.
            $draft = isset($refused->errors()['template'])
                ? WhatsappTemplate::query()->active()->where('meta_name', TemplateChecks::metaName($request->templateName()))->first()
                : null;

            if ($draft !== null) {
                return to_route('messaging.templates.edit', $draft)->withErrors($refused->errors());
            }

            if ($stored && $image !== null) {
                $images->forget($image);
            }

            throw ValidationException::withMessages($refused->errors());
        }

        return to_route('messaging.templates')->with('toast', self::saved($template->name, $request->submits(), false));
    }

    public function update(SaveWhatsappTemplateRequest $request, WhatsappTemplate $template, WhatsappTemplates $templates, TemplateImages $images): RedirectResponse
    {
        abort_if($template->isArchived(), 404);
        $wasApproved = $template->status() === TemplateStatus::Approved;
        [$image, $stored] = self::image($request, $images, $template);

        try {
            $templates->change(self::userId($request), $template, $request->templateName(), $request->language(), $request->content($image), $request->submits());
        } catch (TemplateRefused $refused) {
            // A submission Meta could not take still saved the draft, with its image.
            if ($stored && $image !== null && $template->refresh()->latest->header_image !== $image) {
                $images->forget($image);
            }

            throw ValidationException::withMessages($refused->errors());
        }

        return to_route('messaging.templates')->with('toast', self::saved($template->refresh()->name, $request->submits(), $wasApproved));
    }

    /**
     * @return array<string, mixed>
     */
    private static function editorProps(): array
    {
        return [
            'blanks' => TemplateViews::blanks(),
            'languages' => self::languages(),
            'buttonTexts' => array_combine(
                array_map(fn (ButtonKind $kind): string => $kind->value, ButtonKind::cases()),
                array_map(fn (ButtonKind $kind): string => __($kind->defaultText()), ButtonKind::cases()),
            ),
            'limits' => [
                'name' => TemplateChecks::NAME_MAX,
                'header' => TemplateChecks::HEADER_MAX,
                'body' => TemplateChecks::BODY_MAX,
                'footer' => TemplateChecks::FOOTER_MAX,
                'buttons' => TemplateChecks::BUTTONS_MAX,
                'buttonText' => TemplateChecks::BUTTON_TEXT_MAX,
                'imageKb' => TemplateImages::MAX_KB,
            ],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function languages(): array
    {
        return array_map(fn (TemplateLanguage $language): array => ['value' => $language->value, 'label' => __($language->label())], TemplateLanguage::cases());
    }

    /**
     * The header image the save holds: a new one, stored first; the template's own when kept; else none.
     *
     * @return array{0: string|null, 1: bool} the path, and whether it was stored now
     */
    private static function image(SaveWhatsappTemplateRequest $request, TemplateImages $images, ?WhatsappTemplate $template): array
    {
        if (($file = $request->newImage()) !== null) {
            return [$images->store($file), true];
        }

        return [$request->boolean('keep_image') ? $template?->latest->header_image : null, false];
    }

    /**
     * @return array{id: string, message: string, description: string|null, fakePhone: bool}
     */
    private static function saved(string $name, bool $submitted, bool $wasApproved): array
    {
        $message = match (true) {
            ! $submitted => __('Draft :name saved; not submitted to Meta yet', ['name' => $name]),
            $wasApproved => __('Changes to :name submitted to Meta; Campaigns keep sending the approved version until review finishes', ['name' => $name]),
            default => __(':name submitted to Meta for review (usually within 24 hours)', ['name' => $name]),
        };

        return ['id' => (string) Str::uuid(), 'message' => $message, 'description' => null, 'fakePhone' => false];
    }

    private static function userId(Request $request): int
    {
        /** @var User $user */
        $user = $request->user();

        return $user->id;
    }
}
