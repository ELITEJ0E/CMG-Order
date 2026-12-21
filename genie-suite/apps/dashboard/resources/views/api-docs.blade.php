<!doctype html>
{{--
    The AI data API's docs page (ADR-042, ADR-026): Scramble's own Scalar view, plus a "Get a grant" button that does
    what `php artisan ai:grant <tenant> --minutes=1440` does, so Try it works without a shell on the host.

    - The button issues only to a signed-in Dashboard user, for their own Tenant and plan (DocsGrantController).
      Anyone else gets a link that signs in and comes back here. Production shows neither, as its docs are closed.
    - The grant goes straight into Authorize; the token lives only in this tab, and Copy hands it to curl or the AI
      Engine's client.
    - The panel takes Scalar's own colours, so it follows Scalar's light and dark modes.
--}}
@php
    /** @var \Dedoc\Scramble\GeneratorConfig $config */
    $offersGrant = app()->environment(['local', 'staging']);
    $user = $offersGrant ? auth()->user()?->loadMissing('tenant') : null;
@endphp
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>{{ $config->get('ui.title') ?? config('app.name') . ' - API Docs' }}</title>
    @include('scramble::dev-tools', ['renderer' => 'scalar'])
    @if ($offersGrant)
    <style>
        .grant {
            position: fixed; right: 16px; bottom: 16px; z-index: 20; box-sizing: border-box;
            width: min(340px, calc(100vw - 32px)); padding: 12px 14px; border-radius: 10px;
            border: 1px solid var(--scalar-border-color, #e5e5e5);
            background: var(--scalar-background-1, #fff); color: var(--scalar-color-1, #1a1a1a);
            box-shadow: var(--scalar-shadow-2, 0 4px 16px rgb(0 0 0 / 0.12));
            font: 13px/1.45 var(--scalar-font, system-ui, sans-serif);
        }
        .grant p { margin: 0 0 8px; color: var(--scalar-color-2, #555); }
        .grant strong { color: var(--scalar-color-1, #1a1a1a); font-weight: 600; }
        .grant .row { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        .grant button, .grant a.button {
            appearance: none; cursor: pointer; text-decoration: none; font: inherit; font-weight: 600;
            padding: 6px 12px; border-radius: 6px; border: 1px solid transparent;
            background: var(--scalar-color-accent, #0f62fe); color: var(--scalar-background-1, #fff);
        }
        .grant button.quiet {
            background: transparent; color: var(--scalar-color-1, #1a1a1a);
            border-color: var(--scalar-border-color, #e5e5e5);
        }
        .grant button:disabled { opacity: 0.6; cursor: progress; }
        .grant code {
            display: block; margin: 0 0 8px; padding: 6px 8px; border-radius: 6px; overflow-wrap: anywhere;
            background: var(--scalar-background-2, #f6f6f6); font: 12px/1.4 var(--scalar-font-code, ui-monospace, monospace);
        }
        .grant [hidden] { display: none; }
        .grant .error { color: var(--scalar-color-red, #c0392b); }
    </style>
    @endif
</head>
<body>
<div id="app"></div>
@if ($offersGrant)
<aside class="grant" aria-label="Data grant">
    @if ($user)
        <div data-grant-ready>
            <p>Try it needs a data grant. Get one for <strong>{{ $user->tenant?->tenant_name ?? 'your Tenant' }}</strong>, valid for 24 hours.</p>
            <div class="row"><button type="button" data-grant-button>Get a 24-hour grant</button></div>
        </div>
        <div data-grant-issued hidden>
            <p>A grant for <strong data-grant-tenant></strong> is in Authorize, valid until <strong data-grant-until></strong>.</p>
            <code data-grant-token></code>
            <div class="row">
                <button type="button" class="quiet" data-grant-copy>Copy</button>
                <button type="button" class="quiet" data-grant-button>Get another</button>
            </div>
        </div>
        <p class="error" data-grant-error hidden></p>
    @else
        <p>Try it needs a data grant. Sign in to the Dashboard to get one for your Tenant.</p>
        <div class="row"><a class="button" href="{{ url('/docs/api/ai/sign-in') }}">Sign in</a></div>
    @endif
</aside>
@endif
<script src="{{ $config->renderer()->get('cdn', 'https://cdn.jsdelivr.net/npm/@scalar/api-reference') }}"></script>

<script>
    const CSRF_TOKEN_COOKIE_KEY = "XSRF-TOKEN";
    const CSRF_TOKEN_HEADER_KEY = "X-XSRF-TOKEN";
    const getCookieValue = (key) => {
        const cookie = document.cookie.split(';').find((cookie) => cookie.trim().startsWith(key));
        return cookie?.split("=")[1];
    };

    const configuration = {
        content: @json($spec),
        ...@json($config->renderer()->all(except: ['cdn', 'credentials'])),
        onBeforeRequest: ({ requestBuilder }) => {
            requestBuilder.headers.set(CSRF_TOKEN_HEADER_KEY, decodeURIComponent(getCookieValue(CSRF_TOKEN_COOKIE_KEY)))
        },
        customFetch: (input, init) => {
            return window.fetch(input, { ...init, credentials: @json($config->renderer()->get('credentials', 'include')) })
        }
    };

    const reference = Scalar.createApiReference('#app', configuration);

    @if ($user)
    (() => {
        const panel = document.querySelector('.grant');
        const find = (name) => panel.querySelector(`[data-grant-${name}]`);
        const show = (name, on) => { find(name).hidden = !on; };
        let token = null;

        const authorize = (value) => reference.updateConfiguration({
            ...configuration,
            authentication: {
                preferredSecurityScheme: 'dataGrant',
                securitySchemes: { dataGrant: { token: value } },
            },
        });

        const failure = (status) => ({
            401: 'You were signed out. Reload the page and sign in again.',
            419: 'The page has expired. Reload it, then try again.',
            429: 'Too many grants this minute. Wait a moment, then try again.',
        })[status] ?? `The grant failed (HTTP ${status}). Try again, or use php artisan ai:grant.`;

        const issue = async (button) => {
            button.disabled = true;
            show('error', false);
            try {
                const response = await fetch(@json(url('/docs/api/ai/grant')), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        [CSRF_TOKEN_HEADER_KEY]: decodeURIComponent(getCookieValue(CSRF_TOKEN_COOKIE_KEY) ?? ''),
                    },
                });
                if (!response.ok) throw new Error(failure(response.status));

                const grant = await response.json();
                token = grant.token;
                authorize(token);

                find('tenant').textContent = `${grant.tenant.name} (Tenant ${grant.tenant.id})`;
                find('until').textContent = new Date(grant.expires_at).toLocaleString(undefined, {
                    day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
                });
                find('token').textContent = token;
                show('ready', false);
                show('issued', true);
            } catch (error) {
                find('error').textContent = error instanceof TypeError ? 'The network failed. Try again.' : error.message;
                show('error', true);
            } finally {
                button.disabled = false;
            }
        };

        panel.querySelectorAll('[data-grant-button]').forEach((button) => button.addEventListener('click', () => issue(button)));
        find('copy').addEventListener('click', async (event) => {
            const button = event.currentTarget;
            try {
                await navigator.clipboard.writeText(token);
                button.textContent = 'Copied';
            } catch {
                // Staging serves plain HTTP, where the clipboard API is missing: select the token to copy by hand.
                getSelection().selectAllChildren(find('token'));
                button.textContent = 'Press ⌘C';
            }
            setTimeout(() => { button.textContent = 'Copy'; }, 1500);
        });
    })();
    @endif
</script>
</body>
</html>
