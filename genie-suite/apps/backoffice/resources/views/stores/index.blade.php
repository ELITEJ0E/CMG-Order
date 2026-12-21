@extends('layouts.app')

@section('title', 'Stores — Genie Portal')
@section('heading', 'Stores')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-500">Stores for <span class="font-medium text-slate-700">{{ optional($currentBusiness)->name }}</span></p>
        <div class="flex flex-wrap items-center gap-2">
            {{-- Download CSV template --}}
            <a href="{{ route('portal.stores.template') }}"
               class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4">
                    <path d="M12 3v12M7 10l5 5 5-5M5 21h14"/>
                </svg>
                Template
            </a>

            {{-- Upload filled template --}}
            <form method="POST" action="{{ route('portal.stores.import') }}" enctype="multipart/form-data"
                  class="flex items-center gap-2" id="import-form">
                @csrf
                <input type="file" name="file" accept=".csv,text/csv" required
                       class="hidden" id="import-file" onchange="document.getElementById('import-form').submit()">
                <button type="button" onclick="document.getElementById('import-file').click()"
                        class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4">
                        <path d="M12 21V9M7 14l5-5 5 5M5 3h14"/>
                    </svg>
                    Bulk upload
                </button>
            </form>

            <a href="{{ route('portal.stores.create') }}"
               class="inline-flex items-center gap-1.5 rounded-full bg-genie-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm shadow-genie-600/30 transition hover:bg-genie-700">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                    <path d="M10 5a.75.75 0 0 1 .75.75v3.5h3.5a.75.75 0 0 1 0 1.5h-3.5v3.5a.75.75 0 0 1-1.5 0v-3.5h-3.5a.75.75 0 0 1 0-1.5h3.5v-3.5A.75.75 0 0 1 10 5z"/>
                </svg>
                New store
            </a>
        </div>
    </div>

    {{-- Import errors (row-numbered) --}}
    @if ($errors->has('import'))
        <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-semibold">Import failed — no changes were made. Fix these rows and try again:</p>
            <ul class="mt-2 max-h-48 list-inside list-disc space-y-1 overflow-y-auto">
                @foreach ((array) $errors->get('import') as $err)
                    @foreach ((array) $err as $line)<li>{{ $line }}</li>@endforeach
                @endforeach
            </ul>
        </div>
    @elseif ($errors->has('file'))
        <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ $errors->first('file') }}
        </div>
    @endif

    @if (session('status'))
        <div role="status" class="mb-6 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-800">
            {{ session('status') }}
        </div>
    @endif

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-slate-100 bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-6 py-3 font-medium">Code</th>
                    <th class="px-6 py-3 font-medium">Name</th>
                    <th class="px-6 py-3 font-medium">Tier</th>
                    <th class="px-6 py-3 font-medium">Status</th>
                    <th class="px-6 py-3 font-medium">Orders</th>
                    <th class="px-6 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-50">
                @forelse ($stores as $store)
                    <tr class="transition hover:bg-slate-50">
                        <td class="px-6 py-4 font-mono text-slate-600">{{ $store->code }}</td>
                        <td class="px-6 py-4 font-medium text-slate-900">{{ $store->name }}</td>
                        <td class="px-6 py-4 text-slate-500">{{ $store->tier ?: '—' }}</td>
                        <td class="px-6 py-4">
                            @if ($store->status)
                                <span class="inline-flex items-center gap-1 rounded-full bg-green-50 px-2.5 py-1 text-xs font-medium text-green-700">Active</span>
                            @else
                                <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-500">Inactive</span>
                            @endif
                        </td>
                        <td class="px-6 py-4">
                            <span class="text-xs {{ $store->receive_order ? 'text-green-600' : 'text-slate-400' }}">
                                {{ $store->receive_order ? 'Accepting' : 'Paused' }}
                            </span>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <a href="{{ route('portal.stores.edit', $store->id) }}" class="font-medium text-genie-600 hover:text-genie-700">Edit</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-6 py-16 text-center">
                            <span class="mx-auto grid h-12 w-12 place-items-center rounded-2xl bg-slate-100 text-slate-400">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-6 w-6">
                                    <path d="M3 9l1-5h16l1 5M4 9v11h16V9M9 20v-6h6v6"/>
                                </svg>
                            </span>
                            <p class="mt-4 font-medium text-slate-900">No stores yet</p>
                            <p class="mt-1 text-sm text-slate-500">Create your first store to start taking orders.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
