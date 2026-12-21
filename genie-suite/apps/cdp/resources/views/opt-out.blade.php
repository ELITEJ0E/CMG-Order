{{--
    The opt-out page (slices 9b and 9d). $state is one of:
    - invalid: the link or token does not work ($hint says what to do);
    - confirm: the SMS link was opened; the Member opts out by pressing the button, never by opening the link (D3);
    - opted_out, opted_in, nothing_to_restore: what was done, with the form for the other way when $code is set (D8).
--}}
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">

        @fonts

        @vite(['resources/css/app.css'])
        <title>{{ match ($state) {
            'invalid' => __('Link no longer works'),
            'confirm' => __('Opt out'),
            'opted_in' => __('Opted in'),
            default => __('Opted out'),
        } }}</title>
    </head>
    <body class="bg-background font-sans text-foreground antialiased">
        <main class="mx-auto flex min-h-svh max-w-md flex-col justify-center gap-3 px-4 py-12">
            @switch ($state)
                @case ('invalid')
                    <h1 class="text-2xl font-semibold" data-test="opt-out-invalid">{{ __('This link no longer works') }}</h1>
                    <p class="text-muted-foreground">{{ $hint }}</p>
                    @break

                @case ('confirm')
                    <h1 class="text-2xl font-semibold" data-test="opt-out-confirm">{{ __('Opt out of :brand\'s marketing messages?', ['brand' => $brand]) }}</h1>
                    <p>{{ __('You will still get the codes you sign in with.') }}</p>
                    {{-- Only the button opts out, never opening the link: link previews and virus scanners open links, and
                         some run a page's scripts, but they do not press its buttons (D3). --}}
                    <form method="post" action="{{ route('opt-out.link.opt-out', $code) }}" class="mt-4">
                        <button type="submit" class="inline-flex h-10 items-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground" data-test="opt-out-submit">{{ __('Opt out') }}</button>
                    </form>
                    @break

                @case ('opted_in')
                    <h1 class="text-2xl font-semibold" data-test="opt-in-done">{{ __('You are opted in again') }}</h1>
                    <p>{{ __(':brand may send you marketing messages again.', ['brand' => $brand]) }}</p>
                    @break

                @case ('nothing_to_restore')
                    <h1 class="text-2xl font-semibold" data-test="opt-in-nothing">{{ __('There was nothing to turn back on') }}</h1>
                    <p>{{ __('You did not opt out of :brand\'s marketing messages here, so nothing has changed.', ['brand' => $brand]) }}</p>
                    @break

                @default
                    <h1 class="text-2xl font-semibold" data-test="opt-out-done">{{ __('You are opted out') }}</h1>
                    <p>{{ __(':brand will no longer send you marketing messages.', ['brand' => $brand]) }}</p>
                    <p class="text-sm text-muted-foreground">{{ __('You will still get the codes you sign in with.') }}</p>
            @endswitch

            @if ($code !== null && $state !== 'confirm')
                @if ($state === 'opted_out')
                    <form method="post" action="{{ route('opt-out.link.opt-in', $code) }}" class="mt-4 flex flex-col gap-2">
                        <p class="text-sm text-muted-foreground">{{ __('Changed your mind?') }}</p>
                        <button type="submit" class="inline-flex h-10 w-fit items-center rounded-md border border-input bg-background px-4 text-sm font-medium" data-test="opt-in">{{ __('Opt in again') }}</button>
                    </form>
                @else
                    <form method="post" action="{{ route('opt-out.link.opt-out', $code) }}" class="mt-4">
                        <button type="submit" class="inline-flex h-10 items-center rounded-md border border-input bg-background px-4 text-sm font-medium" data-test="opt-out">{{ __('Opt out') }}</button>
                    </form>
                @endif
            @endif
        </main>
    </body>
</html>
