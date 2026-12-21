<?php

namespace App\Customer\Content;

use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLog;
use App\Customer\CustomerDatabase;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Banners and Pop-ups (CDP hi-fi v1.0 `content.html`, `banner-editor.html`, `banner-model.js`; group D6): what Members
 * see when they open the Mobile App or the Mini Program. Everyone sees them; there is no targeting or scheduling.
 *
 * - banners are on the Mobile App's homepage only, in the order staff set: a new one goes to the end;
 * - one pop-up shows on each platform at a time: showing one hides any other shown on a platform it shares, and says
 *   which;
 * - an image shows instead of the colour; it is kept on the content disk, and a replaced or removed one is deleted
 *   once the change is saved.
 *
 * Each change is in the Change Log, under Banners and Pop-ups. Changes for a Tenant run one at a time.
 */
final class Content
{
    /** The editor's colours (`banner-model.js` `COLOURS`); any other is typed as a hex code. */
    public const array COLOURS = ['#4f46e5', '#0f766e', '#b45309', '#9f1239', '#1d4ed8'];

    /** What the Change Log keeps of a save. */
    private const array LOGGED = ['message', 'colour', 'image_name', 'button', 'voucher_id', 'shown'];

    public function __construct(private readonly ChangeLog $log, private readonly CurrentTenant $tenant) {}

    /**
     * The content disk, `public` unless CONTENT_DISK says otherwise: its files' URLs are open to anyone, as the apps
     * show them to everyone.
     */
    public static function disk(): Filesystem
    {
        return Storage::disk(config('cdp.content.disk'));
    }

    /**
     * The image's address for the apps and the staff pages, or null for none.
     */
    public static function imageUrl(?string $path): ?string
    {
        return $path === null ? null : self::disk()->url($path);
    }

    public function create(ContentDraft $draft, int $userId): ContentSaved
    {
        return $this->saving(null, $draft, $userId);
    }

    public function update(ContentItem $item, ContentDraft $draft, int $userId): ContentSaved
    {
        return $this->saving($item, $draft, $userId);
    }

    /**
     * Shows or hides it. Showing a pop-up hides any other shown on a platform it shares.
     */
    public function setShown(ContentItem $item, bool $shown, int $userId): ContentSaved
    {
        return $this->log->transaction(function () use ($item, $shown, $userId): ContentSaved {
            $this->lock();
            $item = ContentItem::query()->lockForUpdate()->findOrFail($item->id);

            if ($item->shown === $shown) {
                return new ContentSaved($item);
            }

            $hidden = $shown ? $this->hideOthers($item->kind, $item->id, $item->platforms(), $item->message, $userId) : [];
            $item->update(['shown' => $shown]);
            $this->log->record($userId, ChangeArea::Content, "{$item->kind->value}.".($shown ? 'show' : 'hide'), $this->subject($item), ['shown' => [! $shown, $shown]]);

            return new ContentSaved($item, $hidden);
        });
    }

    /**
     * Moves a banner up (-1) or down (1) a place among the banners. At the top or the bottom already, it stays.
     */
    public function move(ContentItem $item, int $by, int $userId): void
    {
        $this->log->transaction(function () use ($item, $by, $userId): void {
            $this->lock();
            $list = ContentItem::query()->where('kind', $item->kind)->orderBy('position')->orderBy('id')->lockForUpdate()->get()->values();
            $at = $list->search(fn (ContentItem $one): bool => $one->id === $item->id);
            $to = $at === false ? false : $at + ($by < 0 ? -1 : 1);

            if ($at === false || $to < 0 || $to >= $list->count()) {
                return;
            }

            $moved = $list->splice($at, 1)->first();
            $list->splice($to, 0, [$moved]);

            // Numbered afresh from 1, so the order never rests on two the same.
            foreach ($list as $index => $one) {
                if ($one->position !== $index + 1) {
                    $one->update(['position' => $index + 1]);
                }
            }

            $this->log->record($userId, ChangeArea::Content, "{$item->kind->value}.move", $this->subject($moved), ['position' => [$at + 1, $to + 1]]);
        });
    }

    public function delete(ContentItem $item, int $userId): void
    {
        $image = $this->log->transaction(function () use ($item, $userId): ?string {
            $this->lock();
            $item = ContentItem::query()->lockForUpdate()->findOrFail($item->id);
            $item->delete();
            $this->log->record($userId, ChangeArea::Content, "{$item->kind->value}.delete", $this->subject($item), [
                'message' => [$item->message, null],
                'platforms' => [$this->platformNames($item->platforms()), null],
            ]);

            return $item->image_path;
        });

        $this->forget($image);
    }

    /**
     * Saves a new one, or an edit, with what changed in the Change Log. A new image is stored first, and deleted again
     * if the save fails; the image it replaced is deleted once it is saved. A pop-up to be shown hides the others on
     * its platforms first, as the database holds one to each.
     */
    private function saving(?ContentItem $item, ContentDraft $draft, int $userId): ContentSaved
    {
        $image = $draft->image === null ? null : $this->store($draft);

        try {
            [$saved, $old] = $this->log->transaction(function () use ($item, $draft, $image, $userId): array {
                $this->lock();
                $item = $item === null ? new ContentItem(['kind' => $draft->kind]) : ContentItem::query()->lockForUpdate()->findOrFail($item->id);
                $old = $item->image_path;
                $platforms = $item->exists ? $this->platformNames($item->platforms()) : null;
                $hidden = $draft->shown ? $this->hideOthers($item->kind, $item->id, $draft->platforms, $draft->message, $userId) : [];

                $item->fill([
                    ...$this->attributes($draft, $image, $item),
                    'shown' => $draft->shown,
                    'position' => $item->position ?? (int) ContentItem::query()->where('kind', $item->kind)->max('position') + 1,
                ])->save();

                $after = $this->platformNames($draft->platforms);
                $changes = [...($platforms === $after ? [] : ['platforms' => [$platforms, $after]]), ...$this->log->changes($item, self::LOGGED)];

                if ($changes !== []) {
                    $this->log->record($userId, ChangeArea::Content, $item->kind->value.($item->wasRecentlyCreated ? '.create' : '.update'), $this->subject($item), $changes);
                }

                return [new ContentSaved($item, $hidden), $old !== $item->image_path ? $old : null];
            });
        } catch (Throwable $failed) {
            $this->forget($image);

            throw $failed;
        }

        $this->forget($old);

        return $saved;
    }

    /**
     * Hides the other pop-ups shown on any of the platforms, each in the Change Log with the one shown instead.
     *
     * @param  list<ContentPlatform>  $platforms
     * @return list<ContentItem>
     */
    private function hideOthers(ContentKind $kind, ?int $except, array $platforms, string $message, int $userId): array
    {
        if ($kind !== ContentKind::Popup) {
            return [];
        }

        $others = ContentItem::query()
            ->where('kind', ContentKind::Popup)
            ->where('shown', true)
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))
            ->where(function ($query) use ($platforms): void {
                foreach ($platforms as $platform) {
                    $query->orWhere($platform->column(), true);
                }
            })
            ->orderBy('position')
            ->lockForUpdate()
            ->get();

        foreach ($others as $other) {
            $other->update(['shown' => false]);
            $this->log->record($userId, ChangeArea::Content, 'popup.hide', $this->subject($other), [
                'shown' => [true, false],
                'shown_instead' => [null, $message],
            ]);
        }

        return $others->values()->all();
    }

    /**
     * The fields a draft sets, with the image: the new one, the one kept, or none.
     *
     * @return array<string, mixed>
     */
    private function attributes(ContentDraft $draft, ?string $image, ?ContentItem $item): array
    {
        $keep = $image === null && $draft->keepImage && $item?->image_path !== null;

        return [
            'on_app' => $draft->shows(ContentPlatform::App),
            'on_mini' => $draft->shows(ContentPlatform::Mini),
            'message' => $draft->message,
            'colour' => strtolower($draft->colour),
            'image_path' => $image ?? ($keep ? $item->image_path : null),
            'image_name' => $image !== null ? $this->imageName($draft) : ($keep ? $item->image_name : null),
            'image_width' => $image !== null ? $this->dimensions($draft)[0] : ($keep ? $item->image_width : null),
            'image_height' => $image !== null ? $this->dimensions($draft)[1] : ($keep ? $item->image_height : null),
            'button' => $draft->button,
            'voucher_id' => $draft->button === ContentButton::Voucher ? $draft->voucherId : null,
        ];
    }

    private function store(ContentDraft $draft): string
    {
        $extension = $draft->image?->getMimeType() === 'image/png' ? 'png' : 'jpg';
        $path = "content/{$this->tenant->id()}/".Str::uuid().".{$extension}";

        self::disk()->put($path, (string) $draft->image?->getContent());

        return $path;
    }

    /**
     * The file's own name, as staff see it on the editor.
     */
    private function imageName(ContentDraft $draft): string
    {
        return Str::limit((string) $draft->image?->getClientOriginalName(), 200, '');
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function dimensions(ContentDraft $draft): array
    {
        $size = @getimagesize((string) $draft->image?->getRealPath());

        return $size === false ? [0, 0] : [(int) $size[0], (int) $size[1]];
    }

    private function forget(?string $path): void
    {
        if ($path !== null) {
            self::disk()->delete($path);
        }
    }

    /**
     * One change at a time for the Tenant: the one-pop-up rule and the order read what is there now.
     */
    private function lock(): void
    {
        CustomerDatabase::lockFor("content-items:{$this->tenant->id()}");
    }

    /**
     * @return array{0: string, 1: int, 2: string}
     */
    private function subject(ContentItem $item): array
    {
        return [$item->kind->value, $item->id, $item->message];
    }

    /**
     * @param  list<ContentPlatform>  $platforms
     * @return list<string>
     */
    private function platformNames(array $platforms): array
    {
        return array_map(fn (ContentPlatform $platform): string => $platform->value, $platforms);
    }
}
