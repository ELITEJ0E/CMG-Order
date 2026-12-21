<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\MiniConfig;
use Genie\Shared\Mini\MiniNavTabs;
use Genie\Shared\Support\IconResizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Mini program customization module.
 *
 * Owners can only change a constrained set of things — color theme, logo, and a
 * few images — NOT the layout/design, which comes from the `mini` app templates.
 * Edits go into a DRAFT; the live mini program only reads PUBLISHED settings.
 * "Publish" copies draft -> published.
 */
class MiniConfigController extends Controller
{
    private function business(Request $request): Business
    {
        /** @var Business|null $business */
        $business = $request->attributes->get('current_business');
        abort_if($business === null, 404, 'No business selected. Create one first.');

        return $business;
    }

    private function configFor(Business $business): MiniConfig
    {
        return $business->miniConfig()->firstOrCreate(
            ['business_id' => $business->id],
            ['draft_settings' => [], 'published_settings' => []],
        );
    }

    public function edit(Request $request): View
    {
        $business = $this->business($request);
        $config = $this->configFor($business);

        $base = rtrim((string) config('services.genie_mini.url'), '/');
        $version = (string) config('services.genie_mini.version', 'v1');
        $liveUrl = "{$base}/{$business->slug}/{$version}/menu"; // the menu is the landing page
        $previewBase = "{$base}/{$business->slug}/{$version}/preview";

        // Service types this business supports, each with its draft icon (if any).
        $serviceTypes = $business->serviceTypes()
            ->pluck('service_type')
            ->map(fn ($t) => [
                'value' => $t,
                'label' => \Genie\Shared\Enums\ServiceType::tryFrom($t)?->label()
                    ?? ucfirst(str_replace('_', ' ', (string) $t)),
            ])
            ->values()
            ->all();

        return view('mini.edit', [
            'business' => $business,
            'serviceTypes' => $serviceTypes,
            'config' => $config,
            'draft' => $config->draft_settings ?? [],
            'hasUnpublished' => $config->hasUnpublishedChanges(),
            'liveUrl' => $liveUrl,
            'previewBase' => $previewBase,
        ]);
    }

    /**
     * Save the DRAFT only. Does not affect the live mini program.
     */
    public function saveDraft(Request $request): RedirectResponse
    {
        $business = $this->business($request);
        $config = $this->configFor($business);

        $config->draft_settings = $this->validatedSettings($request, $business, $config->draft_settings ?? []);
        $config->updated_by = $request->user()->id;
        $config->save();

        return redirect()->to($this->editUrl($request))->with('status', 'Draft saved.');
    }

    /**
     * Save the draft (so the latest edits are captured) then PUBLISH it.
     */
    public function publish(Request $request): RedirectResponse
    {
        $business = $this->business($request);
        $config = $this->configFor($business);

        $config->draft_settings = $this->validatedSettings($request, $business, $config->draft_settings ?? []);
        $config->updated_by = $request->user()->id;
        $config->save();

        $config->publish();

        return redirect()->to($this->editUrl($request))->with('status', 'Your mini program is now live.');
    }

    /**
     * Validate + merge only the ALLOWED customization keys. Anything else is
     * ignored, so owners cannot inject arbitrary design/layout changes.
     *
     * @param  array<string, mixed>  $existing
     * @return array<string, mixed>
     */
    private function validatedSettings(Request $request, Business $business, array $existing): array
    {
        $hex = ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];

        $request->validate([
            'tokens.background_page' => $hex,
            'tokens.surface_soft' => $hex,
            'tokens.action_primary' => $hex,
            'tokens.text_primary' => $hex,
            'tokens.text_secondary' => $hex,
            'tokens.surface_white' => $hex,
            'tokens.accent' => $hex,
            'logo' => ['nullable', 'image', 'max:2048'],
            // Home page: show/hide the service type section.
            'show_service_types' => ['nullable', 'boolean'],
            // Raster only (no SVG) so uploaded icons can't carry scripts.
            'service_type_icons.*' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_service_type_icons' => ['nullable', 'array'],
            'remove_service_type_icons.*' => ['string'],
            // Bottom nav bar (labels + icons).
            'nav' => ['nullable', 'array'],
            'nav.*' => ['nullable', 'string', 'max:'.MiniNavTabs::LABEL_MAX],
            'nav_icons.*' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:'.MiniNavTabs::ICON_MAX_KB],
            'remove_nav_icons' => ['nullable', 'array'],
            'remove_nav_icons.*' => ['string'],
        ], [
            'nav.*.max' => 'Navigation labels can be up to '.MiniNavTabs::LABEL_MAX.' characters.',
            'nav_icons.*.mimes' => 'Navigation icons must be PNG, JPG or WebP.',
            'nav_icons.*.max' => 'Navigation icons must be '.(MiniNavTabs::ICON_MAX_KB / 1024).' MB or smaller.',
        ]);

        $settings = $existing;

        // Color tokens: only keep known keys with valid hex (defaults fill the rest).
        $tokens = (array) $request->input('tokens', []);
        foreach (\Genie\Shared\Mini\MiniThemeTokens::keys() as $key) {
            $v = $tokens[$key] ?? null;
            if (is_string($v) && \Genie\Shared\Mini\MiniThemeTokens::isValidHex($v)) {
                $settings[$key] = strtoupper($v);
            }
        }

        if ($request->hasFile('logo')) {
            $settings['logo'] = $request->file('logo')->store('mini/logos', 'public');
        }
        // Hero image + gallery are no longer edited here (they move to their own
        // module); any values already stored are left untouched.

        // Home page: service type section on/off (default on).
        if ($request->has('show_service_types')) {
            $settings['show_service_types'] = $request->boolean('show_service_types');
        }

        // Service type icons: one optional icon per type the business supports.
        // Uploads for unknown types are ignored; "remove" clears a type's icon so
        // the mini program shows no icon for it.
        $allowedTypes = $business->serviceTypes()->pluck('service_type')->all();
        $icons = array_intersect_key(
            (array) ($settings['service_type_icons'] ?? []),
            array_flip($allowedTypes),
        );
        foreach ((array) $request->input('remove_service_type_icons', []) as $type) {
            unset($icons[$type]);
        }
        foreach ((array) $request->file('service_type_icons', []) as $type => $file) {
            if ($file && in_array($type, $allowedTypes, true)) {
                // Save under public/uploads and keep the public URL path in the DB.
                $path = $file->store('mini/service-type-icons', 'uploads');
                if ($path !== false) {
                    $icons[$type] = '/uploads/'.$path;
                }
            }
        }
        if ($icons) {
            $settings['service_type_icons'] = $icons;
        } else {
            unset($settings['service_type_icons']);
        }

        // Bottom nav bar: custom label and/or icon per fixed tab. A blank label (or
        // the default one) means "use the default"; icons are resized to a square
        // PNG so they always fit the nav bar slot.
        $nav = array_intersect_key((array) ($settings['nav_tabs'] ?? []), array_flip(MiniNavTabs::keys()));
        $labels = (array) $request->input('nav', []);
        $removeNavIcons = (array) $request->input('remove_nav_icons', []);
        foreach (MiniNavTabs::keys() as $key) {
            $entry = (array) ($nav[$key] ?? []);

            if (array_key_exists($key, $labels)) {
                $label = MiniNavTabs::cleanLabel($labels[$key]);
                if ($label === '' || $label === MiniNavTabs::TABS[$key]['label']) {
                    unset($entry['label']);
                } else {
                    $entry['label'] = $label;
                }
            }

            if (in_array($key, $removeNavIcons, true)) {
                unset($entry['icon']);
            }
            $file = $request->file("nav_icons.{$key}");
            if ($file instanceof UploadedFile) {
                $url = $this->storeSquareIcon($file, 'mini/nav-icons', MiniNavTabs::ICON_SIZE);
                if ($url !== null) {
                    $entry['icon'] = $url;
                }
            }

            if ($entry) {
                $nav[$key] = $entry;
            } else {
                unset($nav[$key]);
            }
        }
        if ($nav) {
            $settings['nav_tabs'] = $nav;
        } else {
            unset($settings['nav_tabs']);
        }

        // Only keep allowed keys.
        return array_intersect_key($settings, array_flip(MiniConfig::ALLOWED_KEYS));
    }

    /**
     * Back to the editor on the tab the owner was using (e.g. /mini#navigation).
     */
    private function editUrl(Request $request): string
    {
        $tab = (string) $request->input('active_tab');

        return route('portal.mini.edit')
            .(in_array($tab, ['theme'], true) ? "#{$tab}" : '');
    }

    /**
     * Save an icon under public/uploads as a SIZE x SIZE PNG (scaled to fit,
     * transparent padding) and return its public URL path. Falls back to the
     * original file if GD isn't available on this server.
     */
    private function storeSquareIcon(UploadedFile $file, string $dir, int $size): ?string
    {
        $png = IconResizer::squarePng((string) file_get_contents($file->getRealPath()), $size);

        if ($png !== null) {
            $path = $dir.'/'.Str::random(40).'.png';

            return Storage::disk('uploads')->put($path, $png) ? '/uploads/'.$path : null;
        }

        $path = $file->store($dir, 'uploads');

        return $path !== false ? '/uploads/'.$path : null;
    }
}
