<?php

namespace App\Broadcasting\Http;

use App\Broadcasting\Whatsapp\TemplateChecks;
use App\Broadcasting\Whatsapp\TemplateImages;
use App\Messaging\Whatsapp\ButtonKind;
use App\Messaging\Whatsapp\HeaderType;
use App\Messaging\Whatsapp\TemplateButton;
use App\Messaging\Whatsapp\TemplateCategory;
use App\Messaging\Whatsapp\TemplateContent;
use App\Messaging\Whatsapp\TemplateLanguage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * A WhatsApp template as the editor sends it (K4): saved as a draft, or submitted to Meta (`submit`). It comes as form
 * data, for the image, so an empty field or list may be missing. The request checks only its shape; Meta's rules are
 * `TemplateChecks`, which the save applies. A header image is a new PNG or JPG of up to 5 MB, or the one the template
 * has (`keep_image`).
 */
final class SaveWhatsappTemplateRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:'.TemplateChecks::NAME_MAX * 2],
            'language' => ['required', Rule::enum(TemplateLanguage::class)],
            'category' => ['required', Rule::enum(TemplateCategory::class)],
            'header_type' => ['required', Rule::enum(HeaderType::class)],
            'header_text' => ['nullable', 'string', 'max:200'],
            // An image header without one is refused by Meta's checks, as the other parts are.
            'header_image_file' => [
                'nullable', 'file', 'mimes:png,jpg,jpeg', 'mimetypes:image/png,image/jpeg', 'max:'.TemplateImages::MAX_KB,
                'dimensions:min_width=1,max_width=8000,max_height=8000',
            ],
            'keep_image' => ['boolean'],
            'body' => ['nullable', 'string', 'max:4000'],
            'footer' => ['nullable', 'string', 'max:200'],
            'buttons' => ['nullable', 'array', 'max:'.TemplateChecks::BUTTONS_MAX],
            'buttons.*.kind' => ['required', Rule::enum(ButtonKind::class)],
            'buttons.*.text' => ['nullable', 'string', 'max:100'],
            'buttons.*.url' => ['nullable', 'string', 'max:2000'],
            'buttons.*.phone' => ['nullable', 'string', 'max:40'],
            'examples' => ['nullable', 'array'],
            'examples.*' => ['nullable', 'string', 'max:200'],
            'submit' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'header_image_file.mimes' => __('Use a PNG or JPG image.'),
            'header_image_file.mimetypes' => __('Use a PNG or JPG image.'),
            'header_image_file.max' => __('The image is over 5 MB.'),
            'header_image_file.dimensions' => __('This file is not a readable image.'),
            'buttons.max' => __('A template can have :max buttons at most.', ['max' => TemplateChecks::BUTTONS_MAX]),
        ];
    }

    public function templateName(): string
    {
        return (string) $this->input('name');
    }

    public function language(): TemplateLanguage
    {
        return TemplateLanguage::from($this->string('language')->value());
    }

    public function submits(): bool
    {
        return $this->boolean('submit');
    }

    public function newImage(): ?UploadedFile
    {
        $file = $this->file('header_image_file');

        return $this->input('header_type') === HeaderType::Image->value && $file instanceof UploadedFile ? $file : null;
    }

    /**
     * What the template says, with its header image: a new one stored, or the one it keeps.
     */
    public function content(?string $image): TemplateContent
    {
        /** @var list<array{kind: string, text?: string|null, url?: string|null, phone?: string|null}> $buttons */
        $buttons = $this->input('buttons') ?? [];
        /** @var array<string, string|null> $examples */
        $examples = $this->input('examples') ?? [];

        return new TemplateContent(
            TemplateCategory::from($this->string('category')->value()),
            (string) $this->input('body'),
            HeaderType::from($this->string('header_type')->value()),
            $this->input('header_text'),
            $image,
            $this->input('footer'),
            array_map(TemplateButton::fromArray(...), array_values($buttons)),
            array_filter(array_map(fn (?string $example): string => trim((string) $example), $examples)),
        );
    }
}
