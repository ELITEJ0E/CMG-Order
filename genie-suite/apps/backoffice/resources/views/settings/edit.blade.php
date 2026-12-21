@extends('layouts.app')

@section('title', 'Settings — Genie Portal')
@section('heading', 'Business settings')

@section('content')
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

        <div class="rounded-2xl border border-slate-200 bg-white p-8 shadow-sm">
            <div class="flex items-center gap-4">
                <span class="grid h-14 w-14 place-items-center rounded-2xl bg-genie-100 text-xl font-semibold text-genie-700">
                    {{ strtoupper(substr($business->name, 0, 1)) }}
                </span>
                <div>
                    <h2 class="text-xl font-bold tracking-tight text-slate-900">{{ $business->name }}</h2>
                    <p class="text-sm text-slate-500">mini.genie.app/{{ $business->slug }}</p>
                </div>
            </div>

            <hr class="my-8 border-slate-100">

            <form method="POST" action="{{ route('portal.settings.update') }}" class="pw-cols">
                @csrf
                @method('PUT')

                <div class="grid gap-6 sm:grid-cols-2">
                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Business name</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $business->name) }}" required
                               class="mt-2 block w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-slate-900 shadow-sm transition focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/30">
                    </div>
                    <div>
                        <label for="currency" class="block text-sm font-medium text-slate-700">Currency</label>
                        @php($currencies = ['MYR' => 'MYR (RM)', 'USD' => 'USD ($)', 'SGD' => 'SGD (S$)', 'IDR' => 'IDR (Rp)', 'THB' => 'THB (฿)', 'PHP' => 'PHP (₱)', 'VND' => 'VND (₫)'])
                        @php($currentCurrency = old('currency', $business->currency ?? 'MYR'))
                        <select id="currency" name="currency"
                                class="mt-2 block w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-slate-900 shadow-sm transition focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/30">
                            @foreach ($currencies as $code => $label)
                                <option value="{{ $code }}" @selected($currentCurrency === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-400">All stores inherit this currency.</p>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Mini program address</label>
                    <div class="mt-2 flex items-stretch overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
                        <span class="flex items-center px-3 text-sm text-slate-500">mini.genie.app/</span>
                        <input type="text" value="{{ $business->slug }}" disabled
                               class="w-full border-0 bg-slate-50 px-3 py-3 text-slate-500">
                    </div>
                    <p class="mt-1.5 text-xs text-slate-400">The address can't be changed — it would break existing links.</p>
                </div>

                <div class="grid gap-6 sm:grid-cols-2">
                    <div>
                        <label for="email" class="block text-sm font-medium text-slate-700">Contact email</label>
                        <input id="email" type="email" name="email" value="{{ old('email', $business->email) }}"
                               class="mt-2 block w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-slate-900 shadow-sm transition focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/30"
                               placeholder="hello@business.com">
                    </div>
                    <div>
                        <label for="phone" class="block text-sm font-medium text-slate-700">Phone</label>
                        <input id="phone" type="text" name="phone" value="{{ old('phone', $business->phone) }}"
                               class="mt-2 block w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-slate-900 shadow-sm transition focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/30"
                               placeholder="+1 555 000 0000">
                    </div>
                </div>

                <div>
                    <label for="address" class="block text-sm font-medium text-slate-700">Address</label>
                    <input id="address" type="text" name="address" value="{{ old('address', $business->address) }}"
                           class="mt-2 block w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-slate-900 shadow-sm transition focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/30"
                           placeholder="123 Main St, City">
                </div>

                <div>
                    <label for="description" class="block text-sm font-medium text-slate-700">Description</label>
                    <textarea id="description" name="description" rows="4"
                              class="mt-2 block w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-slate-900 shadow-sm transition focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/30"
                              placeholder="Tell customers about your business…">{{ old('description', $business->description) }}</textarea>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">Service types</label>
                    <p class="mt-1 text-xs text-slate-400">The services your business offers. Stores can only enable types selected here.</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach (\Genie\Shared\Enums\ServiceType::cases() as $type)
                            @php($checked = in_array($type->value, old('service_types', $selectedServiceTypes), true))
                            {{-- The checkbox stays in normal flow (sr-only, still submits); the
                                 `peer` classes drive the pill's checked styling reliably. --}}
                            <label class="cursor-pointer select-none rounded-full border px-4 py-1.5 text-sm font-medium transition
                                          border-slate-200 text-slate-600 hover:bg-slate-50
                                          has-[:checked]:border-genie-500 has-[:checked]:bg-genie-50 has-[:checked]:text-genie-700">
                                <input type="checkbox" name="service_types[]" value="{{ $type->value }}" class="sr-only" @checked($checked)>
                                {{ $type->label() }}
                            </label>
                        @endforeach
                    </div>
                </div>

                <div>
                    <label for="status" class="block text-sm font-medium text-slate-700">Status</label>
                    @php($currentStatus = old('status', $business->status))
                    <select id="status" name="status"
                            class="mt-2 block w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-slate-900 shadow-sm transition focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/30">
                        <option value="active" @selected($currentStatus === 'active')>Active</option>
                        <option value="suspended" @selected($currentStatus === 'suspended')>Suspended</option>
                    </select>
                </div>

                <div class="pw-span flex justify-end">
                    <button type="submit"
                            class="inline-flex items-center justify-center rounded-full bg-genie-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm shadow-genie-600/30 transition hover:bg-genie-700">
                        Save changes
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection
