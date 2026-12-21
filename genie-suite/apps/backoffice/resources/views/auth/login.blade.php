@extends('layouts.auth')

@section('title', 'Sign in — Genie Portal')

@section('content')
    <div class="mt-10">
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Sign in</h1>
        <p class="mt-2 text-sm text-slate-500">Welcome back. Enter your details to continue.</p>
    </div>

    @if ($errors->any())
        <div role="alert" class="mt-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (session('status'))
        <div role="status" class="mt-6 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-800">
            {{ session('status') }}
        </div>
    @endif

    <form method="POST" action="{{ route('portal.login.store') }}" class="mt-8 space-y-5">
        @csrf

        <div>
            <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus
                   class="mt-2 block w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-slate-900 shadow-sm transition placeholder:text-slate-400 focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/30"
                   placeholder="you@business.com">
        </div>

        <div>
            <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
            <input id="password" type="password" name="password" required
                   class="mt-2 block w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-slate-900 shadow-sm transition placeholder:text-slate-400 focus:border-genie-500 focus:outline-none focus:ring-2 focus:ring-genie-500/30"
                   placeholder="••••••••">
        </div>

        <label class="flex items-center gap-2 text-sm text-slate-600">
            <input type="checkbox" name="remember" class="h-4 w-4 rounded border-slate-300 text-genie-600 focus:ring-genie-500">
            Remember me
        </label>

        <button type="submit"
                class="inline-flex w-full items-center justify-center rounded-full bg-genie-600 px-7 py-3 text-base font-semibold text-white shadow-lg shadow-genie-600/30 transition hover:bg-genie-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-genie-500 focus-visible:ring-offset-2">
            Sign in
        </button>
    </form>

    <p class="mt-8 text-center text-sm text-slate-500">
        Don't have an account?
        <a href="{{ env('GENIE_LANDING_URL', 'http://localhost:8004') }}/get-started"
           class="font-medium text-genie-600 hover:text-genie-700">Get started</a>
    </p>
@endsection
