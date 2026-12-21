<?php

namespace App\Customer\Content\Http;

use App\Customer\Content\ContentButton;
use App\Customer\Content\ContentDraft;
use App\Customer\Content\ContentItem;
use App\Customer\Content\ContentKind;
use App\Customer\Content\ContentPlatform;
use App\Customer\Vouchers\Voucher;
use Closure;
use Genie\Auth\Access\Entitlement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A banner or pop-up as staff save it (CDP hi-fi v1.0 `banner-editor.html`, D6), in the editor's words:
 *
 * - what it is, chosen once: a banner is on the Mobile App alone; without the Mobile App, a pop-up on the Mini Program
 *   is all a Tenant can add;
 * - a message of up to 60 characters, on a colour or an image (PNG or JPG up to 5 MB): a new one, or the one saved;
 * - what the button opens: a Voucher only when it shows on the Mobile App alone, one that can be given now, or the one
 *   saved already;
 * - whether it shows once saved.
 */
final class SaveContentRequest extends FormRequest
{
    public const int MAX_MESSAGE = 60;

    public const int MAX_IMAGE_KB = 5 * 1024;

    protected function prepareForValidation(): void
    {
        $this->merge([
            'message' => is_string($this->input('message')) ? trim($this->input('message')) : $this->input('message'),
            'colour' => is_string($this->input('colour')) && preg_match('/^[0-9a-fA-F]{6}$/', trim($this->input('colour'))) === 1 ? '#'.trim($this->input('colour')) : $this->input('colour'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $image = $this->input('background') === 'image' && ! ($this->item()?->image_path !== null && $this->boolean('keep_image'));

        return [
            'kind' => $this->item() === null ? ['required', Rule::enum(ContentKind::class)] : ['prohibited'],
            'platforms' => ['required', 'array', 'min:1'],
            'platforms.*' => ['required', 'distinct', Rule::enum(ContentPlatform::class)],
            'message' => ['required', 'string', 'max:'.self::MAX_MESSAGE],
            'background' => ['required', Rule::in(['colour', 'image'])],
            'colour' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'image' => [$image ? 'required' : 'nullable', 'file', 'mimes:png,jpg,jpeg', 'mimetypes:image/png,image/jpeg', 'max:'.self::MAX_IMAGE_KB, 'dimensions:min_width=1,max_width=8000,max_height=8000'],
            'keep_image' => ['boolean'],
            'button' => ['required', Rule::enum(ContentButton::class)],
            'voucher_id' => [Rule::requiredIf($this->input('button') === ContentButton::Voucher->value), 'nullable', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                $voucher = Voucher::query()->find($value);
                $saved = $this->item()?->voucher_id === (int) $value;

                // A Direct to Wallet one too, which nothing gives out but Members have (ADR-049).
                if ($voucher === null || (! $saved && ! $voucher->isOnOffer())) {
                    $fail(__('Choose a voucher that can be given now.'));
                }
            }],
            'shown' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kind.required' => __('Choose a banner or a pop-up.'),
            'kind.enum' => __('Choose a banner or a pop-up.'),
            'platforms.required' => __('Choose at least one platform.'),
            'platforms.min' => __('Choose at least one platform.'),
            'message.required' => __('Add a message to show.'),
            'message.max' => __('Keep the message to :max characters.', ['max' => self::MAX_MESSAGE]),
            'colour.required' => __('Enter a 6 digit hex color code, for example #4F46E5.'),
            'colour.regex' => __('Enter a 6 digit hex color code, for example #4F46E5.'),
            'image.required' => __('Upload a PNG or JPG image, or switch to Color.'),
            'image.mimes' => __('Use a PNG or JPG image.'),
            'image.mimetypes' => __('Use a PNG or JPG image.'),
            'image.max' => __('The image is over 5 MB.'),
            'image.dimensions' => __('This file is not a readable image.'),
            'button.required' => __('Choose what the button opens.'),
            'button.enum' => __('Choose what the button opens.'),
            'voucher_id.required' => __('Choose the voucher to link.'),
        ];
    }

    /**
     * Where it may show: a banner on the Mobile App alone, and without the Mobile App only the Mini Program; a Voucher
     * only for one on the Mobile App alone.
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['kind', 'platforms', 'platforms.*'])) {
                return;
            }

            $platforms = $this->platforms();
            $appAlone = $platforms === [ContentPlatform::App];

            if (! Gate::allows(Entitlement::MobileApp->value) && ($this->kind() === ContentKind::Banner || $platforms !== [ContentPlatform::Mini])) {
                $validator->errors()->add('platforms', __('Without the Mobile App, a pop-up shows on the Mini Program only.'));
            } elseif ($this->kind() === ContentKind::Banner && ! $appAlone) {
                $validator->errors()->add('platforms', __('Banners are in the Mobile App only.'));
            } elseif ($this->input('button') === ContentButton::Voucher->value && ! $appAlone) {
                $validator->errors()->add('button', __('A voucher opens only in the Mobile App. To link one, show it on the Mobile App alone.'));
            }
        }];
    }

    public function draft(): ContentDraft
    {
        $button = ContentButton::from($this->string('button')->toString());

        return new ContentDraft(
            kind: $this->kind(),
            platforms: $this->platforms(),
            message: $this->string('message')->toString(),
            colour: strtolower($this->string('colour')->toString()),
            image: $this->input('background') === 'image' && ($file = $this->file('image')) instanceof UploadedFile ? $file : null,
            keepImage: $this->input('background') === 'image' && $this->boolean('keep_image'),
            button: $button,
            voucherId: $button === ContentButton::Voucher ? $this->integer('voucher_id') : null,
            shown: $this->boolean('shown'),
        );
    }

    private function kind(): ContentKind
    {
        return $this->item()?->kind ?? ContentKind::from($this->string('kind')->toString());
    }

    /**
     * In the prototype's order: the Mobile App, then the Mini Program.
     *
     * @return list<ContentPlatform>
     */
    private function platforms(): array
    {
        $chosen = array_map('strval', (array) $this->input('platforms', []));

        return array_values(array_filter(ContentPlatform::cases(), fn (ContentPlatform $platform): bool => in_array($platform->value, $chosen, true)));
    }

    private function item(): ?ContentItem
    {
        $item = $this->route('item');

        return $item instanceof ContentItem ? $item : null;
    }
}
