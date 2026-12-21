@extends('layouts.app')

@section('title', $type->label().' — Genie Portal')
@section('heading', $type->label())

@section('content')
    @php
        $configured = $record?->isConfigured() ?? false;
        // Badge: Visible / Switched off / Not set up.
        [$badgeText, $badgeClass] = match (true) {
            ! $enabled => ['Hidden — switched off', 'bg-amber-50 text-amber-700'],
            $configured => ['Visible in mini program', 'bg-emerald-50 text-emerald-700'],
            default => ['Not set up', 'bg-slate-100 text-slate-500'],
        };
    @endphp

    <style>
        /* On/off switch (self-contained so it doesn't depend on the CSS build). */
        .pol-switch { display: inline-flex; align-items: center; gap: .625rem; cursor: pointer; user-select: none; }
        .pol-switch input[type="checkbox"] { position: absolute; opacity: 0; width: 1px; height: 1px; }
        .pol-switch-track { position: relative; flex: none; width: 2.75rem; height: 1.5rem; border-radius: 999px;
                            background: #CBD5E1; transition: background .15s; }
        .pol-switch-thumb { position: absolute; top: .1875rem; left: .1875rem; width: 1.125rem; height: 1.125rem;
                            border-radius: 999px; background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.25); transition: transform .15s; }
        .pol-switch input:checked + .pol-switch-track { background: #4F46E5; }
        .pol-switch input:checked + .pol-switch-track .pol-switch-thumb { transform: translateX(1.25rem); }
        .pol-switch input:focus-visible + .pol-switch-track { outline: 2px solid #6366F1; outline-offset: 2px; }
    </style>

    <div class="pw">
        @if ($errors->any())
            <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <ul class="list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="mb-6 flex items-start justify-between gap-4">
            <p class="text-sm text-slate-500">
                Shown to customers in the <span class="font-medium text-slate-700">{{ $business->name }}</span> mini program.
                Write it here, or link to the page on your own website.
            </p>
            <span class="flex-none rounded-full px-3 py-1 text-xs font-medium {{ $badgeClass }}">{{ $badgeText }}</span>
        </div>

        <form method="POST" action="{{ route('portal.settings.policies.update', $type->slug()) }}" id="policy-form"
              class="pw-cols rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            @csrf
            @method('PUT')

            {{-- Show / hide in the mini program's Settings page --}}
            <div class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                <div>
                    <p class="text-sm font-semibold text-slate-900">Show in mini program</p>
                    <p class="mt-0.5 text-xs text-slate-500">When on, customers see this under Profile → Settings. Turn off to hide it without losing your content.</p>
                </div>
                <label class="pol-switch flex-none">
                    <input type="hidden" name="enabled" value="0">
                    <input type="checkbox" name="enabled" value="1" id="policy-enabled" @checked($enabled)>
                    <span class="pol-switch-track" aria-hidden="true"><span class="pol-switch-thumb"></span></span>
                    <span class="text-xs font-semibold text-slate-600" data-enabled-text>{{ $enabled ? 'On' : 'Off' }}</span>
                </label>
            </div>

            {{-- Which source to use --}}
            <fieldset>
                <legend class="text-sm font-semibold text-slate-900">How do you want to provide it?</legend>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    @foreach ([
                        'content' => ['Write it here', 'Use the editor below. Customers read it inside the mini program.'],
                        'url' => ['Link to my website', 'Customers are sent to the page on your website.'],
                    ] as $value => [$title, $hint])
                        <label class="flex cursor-pointer gap-3 rounded-xl border border-slate-200 p-4 transition has-[:checked]:border-genie-500 has-[:checked]:bg-genie-50">
                            <input type="radio" name="mode" value="{{ $value }}" class="mt-0.5" data-policy-mode
                                   @checked($mode === $value)>
                            <span>
                                <span class="block text-sm font-medium text-slate-900">{{ $title }}</span>
                                <span class="mt-0.5 block text-xs text-slate-500">{{ $hint }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            {{-- HTML editor (Quill, loaded by resources/js/app.js) --}}
            <div data-mode-panel="content" @class(['pw-span', 'hidden' => $mode !== 'content'])>
                <label class="block text-sm font-medium text-slate-700">Policy content</label>
                <div class="mt-2 overflow-hidden rounded-xl border border-slate-200 bg-white">
                    <div data-policy-editor data-input="policy-content" class="min-h-[22rem] text-base"></div>
                </div>
                <input type="hidden" name="content" id="policy-content" value="{{ old('content', $record?->content) }}">
                <p class="mt-2 text-xs text-slate-400">Headings, bold/italic, lists, quotes and links are supported. Scripts, images and embedded content are removed when you save.</p>
            </div>

            {{-- External URL --}}
            <div data-mode-panel="url" @class(['pw-span', 'hidden' => $mode !== 'url'])>
                <label for="url" class="block text-sm font-medium text-slate-700">Link to your policy page</label>
                <input id="url" name="url" type="url" inputmode="url" placeholder="https://www.yourwebsite.com/{{ $type->slug() }}"
                       value="{{ old('url', $record?->url) }}"
                       class="mt-2 block w-full rounded-xl border border-slate-200 px-4 py-2.5 text-sm text-slate-900 shadow-sm focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/20">
                <p class="mt-2 text-xs text-slate-400">Must start with https:// (or http://).</p>
            </div>

            <div class="pw-span flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-5">
                <p class="text-xs text-slate-400">
                    Mini program page: <span class="font-mono text-slate-500">{{ $liveUrl }}</span>
                </p>
                <button type="submit"
                        class="inline-flex items-center justify-center rounded-full bg-genie-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm shadow-genie-600/30 transition hover:bg-genie-700">
                    Save
                </button>
            </div>
        </form>
    </div>

    <script>
        // Show only the panel for the chosen source (editor or URL).
        (function () {
            const radios = document.querySelectorAll('[data-policy-mode]');
            const panels = document.querySelectorAll('[data-mode-panel]');
            const sync = () => {
                const mode = document.querySelector('[data-policy-mode]:checked')?.value;
                panels.forEach((p) => p.classList.toggle('hidden', p.dataset.modePanel !== mode));
            };
            radios.forEach((r) => r.addEventListener('change', sync));

            const enabled = document.getElementById('policy-enabled');
            const enabledText = document.querySelector('[data-enabled-text]');
            if (enabled && enabledText) {
                enabled.addEventListener('change', () => { enabledText.textContent = enabled.checked ? 'On' : 'Off'; });
            }
        })();
    </script>
@endsection
