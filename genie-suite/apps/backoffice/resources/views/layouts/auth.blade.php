<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Genie Portal')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <div class="flex min-h-screen">
        {{-- Left: form --}}
        <div class="flex w-full flex-col justify-center px-6 py-12 lg:w-1/2 lg:px-20">
            <div class="mx-auto w-full max-w-sm">
                <a href="/" class="flex items-center gap-2 text-lg font-semibold tracking-tight">
                    <span class="grid h-9 w-9 place-items-center rounded-lg bg-gradient-to-br from-genie-500 to-genie-700 text-white shadow-sm shadow-genie-500/30">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="h-5 w-5">
                            <path d="M12 2 9.5 9.5 2 12l7.5 2.5L12 22l2.5-7.5L22 12l-7.5-2.5z"/>
                        </svg>
                    </span>
                    <span>Genie <span class="text-slate-400">Portal</span></span>
                </a>

                @yield('content')
            </div>
        </div>

        {{-- Right: brand panel --}}
        <div class="relative hidden w-1/2 overflow-hidden bg-gradient-to-br from-genie-600 to-genie-800 lg:block">
            <div class="pointer-events-none absolute -right-16 -top-16 h-80 w-80 rounded-full bg-white/10 blur-3xl"></div>
            <div class="pointer-events-none absolute bottom-0 left-0 h-72 w-72 rounded-full bg-fuchsia-400/20 blur-3xl"></div>
            <div class="relative flex h-full flex-col justify-center px-16 text-white">
                <h2 class="text-3xl font-bold leading-tight">Manage your business with Genie</h2>
                <p class="mt-4 max-w-md text-genie-100">
                    One place to run your mini program, track orders, and grow — backed by an
                    architecture built to stay up.
                </p>
            </div>
        </div>
    </div>
</body>
</html>
