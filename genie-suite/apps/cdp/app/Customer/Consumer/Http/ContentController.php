<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Consumer\ConsumerClient;
use App\Customer\Content\Content;
use App\Customer\Content\ContentButton;
use App\Customer\Content\ContentItem;
use App\Customer\Content\ContentKind;
use App\Customer\Content\ContentPlatform;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/**
 * Banners and Pop-ups (D6): what the Tenant's staff put in front of every Member, for the calling backend's own
 * platform. Everyone sees the same: there is no targeting or scheduling.
 */
#[Group('Content', 'Banners and Pop-ups: what the Tenant shows every customer when they open the mobile app or the mini program. Each backend gets its own: the mobile app its homepage banners and a pop-up, the mini program a pop-up only. No Member Token is needed: everyone sees the same.', weight: 7)]
final class ContentController
{
    /**
     * List the banners and the pop-up
     *
     * The homepage banners in the order the Tenant set, and the pop-up to show when the app or the mini program opens,
     * or null for none: one shows on each at a time. Only those the Tenant shows now; one whose button opens a Voucher
     * that can't be given now (paused, ended, expired or out of copies), or a Direct to Wallet one not in Wallets now,
     * is left out. The mini program has no homepage
     * banners: `banners` is always empty for it. Images are served from their `image_url` to anyone; show the colour
     * when there is none.
     */
    public function index(Request $request): array
    {
        $platform = ContentPlatform::of(ConsumerClient::of($request));
        $items = ContentItem::query()->with('voucher')->on($platform)->where('shown', true)->inOrder()->get()
            ->filter(fn (ContentItem $item): bool => $item->button !== ContentButton::Voucher || $item->voucher !== null
                && ($item->voucher->isDirect() ? $item->voucher->isInWallets() : $item->voucher->isIssuable()));
        $popup = $items->first(fn (ContentItem $item): bool => $item->kind === ContentKind::Popup);

        return ['data' => [
            /**
             * The homepage banners, first shown first.
             *
             * @var list<array{id: int, message: string, colour: string, image_url: string|null, image_width: int|null, image_height: int|null, button: 'menu'|'membership'|'app_download'|'voucher', voucher: array{id: int, name: string}|null}>
             */
            'banners' => $platform === ContentPlatform::App
                ? $items->filter(fn (ContentItem $item): bool => $item->kind === ContentKind::Banner)->map(fn (ContentItem $item): array => self::item($item))->values()->all()
                : [],
            /**
             * The pop-up to show when the customer opens the app or the mini program, or null for none.
             *
             * @var array{id: int, message: string, colour: string, image_url: string|null, image_width: int|null, image_height: int|null, button: 'menu'|'membership'|'app_download'|'voucher', voucher: array{id: int, name: string}|null}|null
             */
            'popup' => $popup === null ? null : self::item($popup),
        ]];
    }

    /**
     * @return array{id: int, message: string, colour: string, image_url: string|null, image_width: int|null, image_height: int|null, button: string, voucher: array{id: int, name: string}|null}
     */
    private static function item(ContentItem $item): array
    {
        return [
            'id' => $item->id,
            // Up to 60 characters.
            'message' => $item->message,
            // The background, #rrggbb, behind the image if there is one.
            'colour' => $item->colour,
            'image_url' => Content::imageUrl($item->image_path),
            'image_width' => $item->image_width,
            'image_height' => $item->image_height,
            // What the button opens: the menu, the membership page, the app's download page, or a Voucher (the mobile app only).
            'button' => $item->button->value,
            'voucher' => $item->voucher === null ? null : ['id' => $item->voucher->id, 'name' => $item->voucher->name],
        ];
    }
}
