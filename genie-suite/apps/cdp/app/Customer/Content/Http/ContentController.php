<?php

namespace App\Customer\Content\Http;

use App\Customer\Content\Content;
use App\Customer\Content\ContentItem;
use App\Customer\Content\ContentKind;
use App\Customer\Content\ContentPlatform;
use App\Customer\Content\ContentSaved;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherWallets;
use App\Models\User;
use Genie\Auth\Access\Entitlement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Banners and Pop-ups (CDP hi-fi v1.0 `content.html`, `banner-editor.html`; D6), for staff who manage Campaigns: All
 * Banners and Pop-ups lists them by platform beside a preview of the phone, and opens each in the editor; there is no
 * record page. Without the Mobile App, a Tenant has the Mini Program's pop-ups only.
 */
final class ContentController
{
    public function index(Request $request): Response
    {
        $app = Gate::allows(Entitlement::MobileApp->value);
        $items = ContentItem::query()->with('voucher')->inOrder()->get();

        return Inertia::render('Content/Index', [
            'items' => $items->map(fn (ContentItem $item): array => self::row($item))->values()->all(),
            'mobileApp' => $app,
            // The platform the list was on, after a save there.
            'platform' => $app && $request->query('on') !== 'mini' ? 'app' : 'mini',
        ]);
    }

    public function create(Request $request, VoucherWallets $wallets): Response
    {
        $app = Gate::allows(Entitlement::MobileApp->value);
        $kind = $app ? ContentKind::tryFrom((string) $request->query('type')) : ContentKind::Popup;
        $on = $app && $request->query('on') !== 'mini' ? ContentPlatform::App : ContentPlatform::Mini;

        return Inertia::render('Content/Edit', [
            'item' => null,
            'kind' => $kind?->value,
            'platform' => $kind === ContentKind::Banner ? 'app' : $on->value,
            ...$this->shared($wallets, null),
        ]);
    }

    public function store(SaveContentRequest $request, Content $content): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->saved($content->create($request->draft(), $user->id), created: true);
    }

    public function edit(ContentItem $item, VoucherWallets $wallets): Response
    {
        $item->load('voucher');

        return Inertia::render('Content/Edit', [
            'item' => self::row($item),
            'kind' => $item->kind->value,
            'platform' => $item->platforms()[0]->value,
            ...$this->shared($wallets, $item),
        ]);
    }

    public function update(SaveContentRequest $request, ContentItem $item, Content $content): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->saved($content->update($item, $request->draft(), $user->id), created: false);
    }

    public function shown(Request $request, ContentItem $item, Content $content): RedirectResponse
    {
        $request->validate(['shown' => ['required', 'boolean']]);
        /** @var User $user */
        $user = $request->user();
        $saved = $content->setShown($item, $request->boolean('shown'), $user->id);
        $what = $item->kind === ContentKind::Banner ? __('Banner') : __('Pop-up');

        return back()->with('toast', self::toast(
            $saved->item->shown ? __(':what shown: “:message”', ['what' => $what, 'message' => self::quoted($item)]) : __(':what hidden: “:message”', ['what' => $what, 'message' => self::quoted($item)]),
            self::hiddenLine($saved),
        ));
    }

    public function move(Request $request, ContentItem $item, Content $content): RedirectResponse
    {
        $request->validate(['by' => ['required', 'integer', 'in:-1,1']]);
        /** @var User $user */
        $user = $request->user();
        $content->move($item, $request->integer('by'), $user->id);

        return back();
    }

    public function destroy(Request $request, ContentItem $item, Content $content): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $content->delete($item, $user->id);
        $what = $item->kind === ContentKind::Banner ? __('Banner') : __('Pop-up');

        return back()->with('toast', self::toast(__(':what deleted: :message', ['what' => $what, 'message' => $item->message])));
    }

    /**
     * A banner or pop-up as the list, the preview and the editor read it.
     *
     * @return array<string, mixed>
     */
    public static function row(ContentItem $item): array
    {
        return [
            'id' => $item->id,
            'kind' => $item->kind->value,
            'platforms' => array_map(fn (ContentPlatform $platform): string => $platform->value, $item->platforms()),
            'message' => $item->message,
            'colour' => $item->colour,
            'image' => $item->image_path === null ? null : [
                'url' => Content::imageUrl($item->image_path),
                'name' => $item->image_name,
                'width' => $item->image_width,
                'height' => $item->image_height,
            ],
            'button' => $item->button->value,
            'voucher' => $item->voucher === null ? null : [
                'id' => $item->voucher->id,
                'name' => $item->voucher->name,
                'problem' => $item->voucher->notOnOfferReason(),
            ],
            'shown' => $item->shown,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function shared(VoucherWallets $wallets, ?ContentItem $item): array
    {
        return [
            'mobileApp' => Gate::allows(Entitlement::MobileApp->value),
            'vouchers' => Gate::allows(Entitlement::MobileApp->value) ? $this->vouchers($wallets, $item) : [],
            'colours' => Content::COLOURS,
            'maxImageKb' => SaveContentRequest::MAX_IMAGE_KB,
        ];
    }

    /**
     * The Vouchers the button may open: those that can be given now, Direct to Wallet ones too (VoucherWallets::onOffer),
     * and the one linked already, with why it can't be given now, so staff see it.
     *
     * @return list<array{id: int, name: string, problem: string|null}>
     */
    private function vouchers(VoucherWallets $wallets, ?ContentItem $item): array
    {
        $issuable = collect($wallets->onOffer())->map(fn (array $voucher): array => ['id' => $voucher['id'], 'name' => $voucher['name'], 'problem' => null])->keyBy('id');
        $linked = $item?->voucher_id === null || $issuable->has($item->voucher_id) ? collect() : Voucher::query()->whereKey($item->voucher_id)->get()
            ->map(fn (Voucher $voucher): array => ['id' => $voucher->id, 'name' => $voucher->name, 'problem' => $voucher->notOnOfferReason() ?? __('That Voucher can\'t be given now.')]);

        return $issuable->values()->concat($linked)->values()->all();
    }

    /**
     * Back to the list on the platform it shows on, with the prototype's toast: where it is, whether everyone sees it,
     * and the pop-ups it hid.
     */
    private function saved(ContentSaved $saved, bool $created): RedirectResponse
    {
        $item = $saved->item;
        $where = implode(__(' and the '), array_map(fn (ContentPlatform $platform): string => self::platformName($platform), $item->platforms()));
        $message = match (true) {
            $item->kind === ContentKind::Banner && $created => __('Banner created on the :where', ['where' => $where]),
            $item->kind === ContentKind::Banner => __('Banner saved on the :where', ['where' => $where]),
            $created => __('Pop-up created on the :where', ['where' => $where]),
            default => __('Pop-up saved on the :where', ['where' => $where]),
        };

        return to_route('content.index', ['on' => $item->platforms()[0]->value])->with('toast', self::toast(
            $message.($item->shown ? __('; everyone sees it') : __('; hidden for now')),
            self::hiddenLine($saved),
        ));
    }

    private static function hiddenLine(ContentSaved $saved): ?string
    {
        return $saved->hidden === [] ? null : __('Now hidden, as one pop-up shows on each platform: :list', [
            'list' => implode(', ', array_map(fn (ContentItem $other): string => '“'.self::quoted($other).'”', $saved->hidden)),
        ]);
    }

    private static function quoted(ContentItem $item): string
    {
        return rtrim($item->message, '.');
    }

    private static function platformName(ContentPlatform $platform): string
    {
        return $platform === ContentPlatform::App ? __('Mobile App') : __('Mini Program');
    }

    /**
     * @return array{id: string, message: string, description: string|null, fakePhone: bool}
     */
    private static function toast(string $message, ?string $description = null): array
    {
        return ['id' => (string) Str::uuid(), 'message' => $message, 'description' => $description, 'fakePhone' => false];
    }
}
