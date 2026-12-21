@extends('layouts.app')

@php($isEdit = $menu->exists)

@section('title', ($isEdit ? 'Edit menu' : 'New menu').' — Genie Portal')
@section('heading', $isEdit ? 'Edit menu' : 'New menu')

@section('content')
    <div class="pw">
        <a href="{{ route('portal.menus.index') }}" class="mb-6 inline-flex items-center gap-1 text-sm font-medium text-slate-500 transition hover:text-slate-900">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 0 1-.02 1.06L8.832 10l3.938 3.71a.75.75 0 1 1-1.04 1.08l-4.5-4.25a.75.75 0 0 1 0-1.08l4.5-4.25a.75.75 0 0 1 1.06.02z" clip-rule="evenodd"/></svg>
            Back to menus
        </a>

        @if ($errors->any())
            <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <ul class="list-inside list-disc space-y-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ $isEdit ? route('portal.menus.update', $menu->id) : route('portal.menus.store') }}"
              enctype="multipart/form-data" class="pw-cols rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            @csrf
            @if ($isEdit) @method('PUT') @endif

            <div>
                <label for="name" class="block text-sm font-medium text-slate-700">Menu name</label>
                <input id="name" name="name" value="{{ old('name', $menu->name) }}" required
                       class="mt-2 block w-full rounded-xl border border-slate-200 px-4 py-2.5 shadow-sm focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/30"
                       placeholder="Standard Menu">
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700">Store tiers</label>
                <p class="mt-1 text-xs text-slate-400">Numeric tiers this menu applies to. Stores with a matching tier show this menu.</p>
                <input name="tiers_csv" value="{{ old('tiers_csv', implode(', ', $tiers)) }}"
                       class="mt-2 block w-full rounded-xl border border-slate-200 px-4 py-2.5 shadow-sm focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/30"
                       placeholder="e.g. 1, 2, 3" id="tiers-input">
                {{-- Hidden inputs built from the CSV on submit. --}}
                <div id="tiers-hidden"></div>
            </div>

            <div>
                <label for="image" class="block text-sm font-medium text-slate-700">Menu image</label>
                @if ($menu->image)<p class="mt-1 text-xs text-slate-400">Current: {{ $menu->image }}</p>@endif
                <input id="image" name="image" type="file" accept="image/*"
                       class="mt-2 block w-full text-sm text-slate-600 file:mr-4 file:rounded-full file:border-0 file:bg-genie-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-genie-700 hover:file:bg-genie-100">
            </div>

            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="status" value="1" @checked(old('status', $menu->status ?? true)) class="h-4 w-4 rounded border-slate-300 text-genie-600 focus:ring-genie-500">
                Active
            </label>

            <div class="pw-span flex items-center justify-between">
                @if ($isEdit)
                    <button form="delete-menu" class="text-sm font-medium text-red-600 hover:text-red-700">Delete menu</button>
                @else<span></span>@endif
                <button type="submit" class="inline-flex items-center justify-center rounded-full bg-genie-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm shadow-genie-600/30 transition hover:bg-genie-700">
                    {{ $isEdit ? 'Save menu' : 'Create menu' }}
                </button>
            </div>
        </form>

        @if ($isEdit)
            <form id="delete-menu" method="POST" action="{{ route('portal.menus.destroy', $menu->id) }}" class="hidden" onsubmit="return confirm('Delete this menu and all its categories/items?');">
                @csrf @method('DELETE')
            </form>
        @endif
    </div>

    <script>
        // Turn the comma-separated tiers field into tiers[] hidden inputs on submit.
        const form = document.querySelector('form[enctype]');
        form?.addEventListener('submit', () => {
            const holder = document.getElementById('tiers-hidden');
            holder.innerHTML = '';
            (document.getElementById('tiers-input').value || '')
                .split(',').map(s => s.trim()).filter(s => s !== '')
                .forEach(v => {
                    const i = document.createElement('input');
                    i.type = 'hidden'; i.name = 'tiers[]'; i.value = v;
                    holder.appendChild(i);
                });
        });
    </script>
@endsection
