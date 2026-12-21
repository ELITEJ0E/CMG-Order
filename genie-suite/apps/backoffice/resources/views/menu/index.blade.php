@extends('layouts.app')

@section('title', 'Menus — Genie Portal')
@section('heading', 'Menus')

@section('content')
    <div class="mb-6 flex items-center justify-between">
        <p class="text-sm text-slate-500">Menus for <span class="font-medium text-slate-700">{{ optional($currentBusiness)->name }}</span></p>
        <a href="{{ route('portal.menus.create') }}"
           class="inline-flex items-center gap-1.5 rounded-full bg-genie-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm shadow-genie-600/30 transition hover:bg-genie-700">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                <path d="M10 5a.75.75 0 0 1 .75.75v3.5h3.5a.75.75 0 0 1 0 1.5h-3.5v3.5a.75.75 0 0 1-1.5 0v-3.5h-3.5a.75.75 0 0 1 0-1.5h3.5v-3.5A.75.75 0 0 1 10 5z"/>
            </svg>
            New menu
        </a>
    </div>

    @if (session('status'))
        <div role="status" class="mb-6 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-800">{{ session('status') }}</div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($menus as $menu)
            <a href="{{ route('portal.menus.show', $menu->id) }}"
               class="group overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition hover:shadow-md">
                <div class="flex h-28 items-center justify-center bg-slate-100">
                    @if ($menu->image)
                        <img src="{{ \Illuminate\Support\Facades\Storage::url($menu->image) }}" class="h-full w-full object-cover">
                    @else
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" class="h-8 w-8 text-slate-300"><path d="M4 6h16M4 12h16M4 18h10"/></svg>
                    @endif
                </div>
                <div class="p-4">
                    <div class="flex items-center justify-between">
                        <h3 class="font-semibold text-slate-900">{{ $menu->name }}</h3>
                        @if ($menu->status)
                            <span class="rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700">Active</span>
                        @else
                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-500">Inactive</span>
                        @endif
                    </div>
                    <p class="mt-1 text-xs text-slate-500">
                        Tiers:
                        @forelse ($menu->tiers as $t)<span class="font-medium text-slate-700">{{ $t->tier }}</span>@if(!$loop->last), @endif @empty none @endforelse
                    </p>
                </div>
            </a>
        @empty
            <div class="col-span-full rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center">
                <p class="font-medium text-slate-900">No menus yet</p>
                <p class="mt-1 text-sm text-slate-500">Create a menu and assign it to one or more store tiers.</p>
            </div>
        @endforelse
    </div>
@endsection
