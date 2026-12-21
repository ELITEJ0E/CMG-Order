@extends('layouts.app')

@section('title', 'Businesses — Genie Portal')
@section('heading', 'Businesses')

@section('content')
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
            <h2 class="text-sm font-semibold text-slate-900">Your businesses</h2>
        </div>

        @forelse ($businesses as $business)
            {{-- Switching selects the business, then lands on its settings page. --}}
            <form method="POST" action="{{ route('portal.businesses.switch') }}" class="border-b border-slate-50 last:border-0">
                @csrf
                <input type="hidden" name="business_id" value="{{ $business->id }}">
                <input type="hidden" name="redirect_to" value="settings">
                <button type="submit" class="flex w-full items-center justify-between px-6 py-4 text-left transition hover:bg-slate-50">
                    <div class="flex items-center gap-3">
                        <span class="grid h-10 w-10 place-items-center rounded-xl bg-genie-100 text-sm font-semibold text-genie-700">
                            {{ strtoupper(substr($business->name, 0, 1)) }}
                        </span>
                        <div>
                            <p class="font-medium text-slate-900">{{ $business->name }}</p>
                            <p class="text-sm text-slate-500">mini.genie.app/{{ $business->slug }}</p>
                        </div>
                    </div>
                    <span class="inline-flex items-center gap-1 text-sm font-medium text-genie-600">
                        Manage
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                            <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02z" clip-rule="evenodd"/>
                        </svg>
                    </span>
                </button>
            </form>
        @empty
            <div class="px-6 py-16 text-center">
                <span class="mx-auto grid h-12 w-12 place-items-center rounded-2xl bg-slate-100 text-slate-400">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-6 w-6">
                        <path d="M4 7h16M4 7v13h16V7M4 7l2-3h12l2 3"/>
                    </svg>
                </span>
                <p class="mt-4 font-medium text-slate-900">No businesses yet</p>
                <p class="mt-1 text-sm text-slate-500">Your businesses will appear here once created.</p>
            </div>
        @endforelse
    </div>
@endsection
