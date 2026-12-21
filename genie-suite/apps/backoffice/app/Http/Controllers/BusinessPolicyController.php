<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessPolicy;
use Genie\Shared\Enums\PolicyType;
use Genie\Shared\Support\HtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Settings → policy pages (Terms of Service, Privacy, Refund, Shipping/Delivery)
 * for the CURRENT business. For each policy the owner picks ONE source:
 *   - "content": written in the HTML editor (sanitized before saving), or
 *   - "url": a link to the page on their own website.
 * The mini program shows the content, or redirects to the URL.
 */
class BusinessPolicyController extends Controller
{
    private function current(Request $request): Business
    {
        /** @var Business|null $business */
        $business = $request->attributes->get('current_business');
        abort_if($business === null, 404, 'No business selected. Create one first.');

        return $business;
    }

    private function type(string $policy): PolicyType
    {
        $type = PolicyType::fromSlug($policy);
        abort_if($type === null, 404);

        return $type;
    }

    public function edit(Request $request, string $policy): View
    {
        $business = $this->current($request);
        $type = $this->type($policy);

        $record = $business->policies()->where('type', $type->value)->first();

        $base = rtrim((string) config('services.genie_mini.url'), '/');
        $version = (string) config('services.genie_mini.version', 'v1');

        return view('settings.policies.edit', [
            'business' => $business,
            'type' => $type,
            'record' => $record,
            'mode' => old('mode', $record?->mode ?? BusinessPolicy::MODE_CONTENT),
            'enabled' => (bool) old('enabled', $record?->enabled ?? true),
            'liveUrl' => "{$base}/{$business->slug}/{$version}/policies/{$type->slug()}",
        ]);
    }

    public function update(Request $request, string $policy): RedirectResponse
    {
        $business = $this->current($request);
        $type = $this->type($policy);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'mode' => ['required', Rule::in([BusinessPolicy::MODE_CONTENT, BusinessPolicy::MODE_URL])],
            'content' => ['nullable', 'string', 'max:200000'],
            'url' => ['nullable', 'required_if:mode,url', 'url:http,https', 'max:2048'],
        ], [
            'url.required_if' => 'Enter the link to your policy page, or choose "Write it here".',
            'url.url' => 'The link must start with http:// or https://.',
        ]);

        $content = HtmlSanitizer::clean($validated['content'] ?? null);

        $business->policies()->updateOrCreate(
            ['type' => $type->value],
            [
                'enabled' => $request->boolean('enabled'),
                'mode' => $validated['mode'],
                'content' => $content !== '' ? $content : null,
                'url' => $validated['url'] ?? null,
                'updated_by' => $request->user()->id,
            ],
        );

        $note = match (true) {
            ! $request->boolean('enabled') => ' It is switched off, so it won\'t show in your mini program.',
            $validated['mode'] === BusinessPolicy::MODE_CONTENT && $content === '' => ' It is empty, so it won\'t show in your mini program yet.',
            default => '',
        };

        return redirect()
            ->route('portal.settings.policies.edit', $type->slug())
            ->with('status', "{$type->label()} saved.{$note}");
    }
}
