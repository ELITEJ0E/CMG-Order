<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Access not available') }} · {{ config('app.name') }}</title>
    <style>
        body { margin: 0; font-family: system-ui, sans-serif; background: #f6f7fb; color: #1b2240; }
        main { max-width: 28rem; margin: 15vh auto; padding: 2rem; background: #fff; border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        h1 { font-size: 1.25rem; margin: 0 0 .75rem; }
        p { line-height: 1.5; color: #4a5175; }
        nav { display: flex; gap: 1rem; margin-top: 1.5rem; }
        a { color: #3b4bdb; }
    </style>
</head>
<body>
<main data-test="genie-auth-refused">
    <h1>{{ __('Access not available') }}</h1>
    <p>{{ $reason }}</p>
    <nav>
        <a href="{{ $signOutUrl }}">{{ __('Sign out') }}</a>
    </nav>
</main>
</body>
</html>
