<!doctype html>
{{--
    The API docs pages (ADR-026): Scramble's own Scalar view, plus what makes Try it quick to repeat. Only this page
    changes, not the API or its rules, and the spec it serves and exports keeps its complete examples.

    - The example events show empty the values that must be new on every send: `event_id`, `tenant_id`, the times
      and the order's `pos_order_id`. Sending fills what is still empty: new UUIDs, the Tenant in `Genie-Tenant-Id`,
      now. A typed value is kept, so resending an `event_id` (to see `duplicate`) stays one edit away.
    - An empty `pos_order_id` is a new order's on `OrderCompleted`, and on `OrderVoided` or `OrderRefunded` the last
      order this browser tab completed (none yet leaves it empty, which is rejected as `schema_invalid`).
    - Every POST to the API gets an `Idempotency-Key` when it has none.
    - Locally, Authorize comes filled with the dev realm's service client (infra/keycloak/README.md).

    Staging serves the page over plain HTTP, where `crypto.randomUUID` is missing, so UUIDs come from
    `crypto.getRandomValues`.
--}}
@php
    /** @var \Dedoc\Scramble\GeneratorConfig $config */
    $devClient = app()->environment('local') ? $config->get('try_it.dev_client') : null;
@endphp
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>{{ $config->get('ui.title') ?? config('app.name') . ' - API Docs' }}</title>
    @include('scramble::dev-tools', ['renderer' => 'scalar'])
</head>
<body>
<div id="app"></div>
<script src="{{ $config->renderer()->get('cdn', 'https://cdn.jsdelivr.net/npm/@scalar/api-reference') }}"></script>

<script>
    const CSRF_TOKEN_COOKIE_KEY = "XSRF-TOKEN";
    const CSRF_TOKEN_HEADER_KEY = "X-XSRF-TOKEN";
    const getCookieValue = (key) => {
        const cookie = document.cookie.split(';').find((cookie) => cookie.trim().startsWith(key));
        return cookie?.split("=")[1];
    };

    const tryIt = (() => {
        const uuid = () => {
            const bytes = crypto.getRandomValues(new Uint8Array(16));
            bytes[6] = (bytes[6] & 0x0f) | 0x40;
            bytes[8] = (bytes[8] & 0x3f) | 0x80;
            const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');
            return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
        };
        const today = () => new Date().toLocaleDateString('en-CA');
        const blank = (value) => value === undefined || value === null || value === '';
        const lastOrder = {
            get() { try { return sessionStorage.getItem('try-it.last-order'); } catch { return null; } },
            set(id) { try { sessionStorage.setItem('try-it.last-order', id); } catch {} },
        };

        // The values each example event leaves empty, and how a send fills them.
        const envelopeFills = { event_id: uuid, occurred_at: () => new Date().toISOString() };
        const dataFills = { completed_at: () => new Date().toISOString(), business_date: today };
        const orderId = (type) => (type === 'OrderCompleted' ? uuid() : lastOrder.get());

        return {
            blankExamples(spec) {
                const examples = spec.paths?.['/events']?.post?.requestBody?.content?.['application/json']?.examples ?? {};
                for (const example of Object.values(examples)) {
                    for (const event of example.value?.events ?? []) {
                        for (const key of [...Object.keys(envelopeFills), 'tenant_id']) if (key in event) event[key] = '';
                        for (const key of ['pos_order_id', ...Object.keys(dataFills)]) if (key in (event.data ?? {})) event.data[key] = '';
                    }
                }
                return spec;
            },

            async fill(request) {
                if (request.method !== 'POST' || new URL(request.url).origin !== location.origin) return request;

                const headers = new Headers(request.headers);
                if (blank(headers.get('Idempotency-Key'))) headers.set('Idempotency-Key', uuid());

                let body = await request.clone().text();
                let batch = null;
                try { batch = JSON.parse(body); } catch {}

                if (Array.isArray(batch?.events)) {
                    for (const event of batch.events) {
                        if (typeof event !== 'object' || event === null) continue;
                        for (const [key, make] of Object.entries(envelopeFills)) if (blank(event[key])) event[key] = make();
                        if (blank(event.tenant_id) && headers.get('Genie-Tenant-Id')) event.tenant_id = headers.get('Genie-Tenant-Id');

                        const data = event.data;
                        if (typeof data !== 'object' || data === null) continue;
                        if (blank(data.pos_order_id)) data.pos_order_id = orderId(event.event_type) ?? '';
                        for (const [key, make] of Object.entries(dataFills)) if (key in data && blank(data[key])) data[key] = make();
                        if (event.event_type === 'OrderCompleted' && !blank(data.pos_order_id)) lastOrder.set(data.pos_order_id);
                    }
                    body = JSON.stringify(batch);
                    console.info('[Try it] sent', batch);
                }

                return new Request(request, { headers, body });
            },
        };
    })();

    Scalar.createApiReference('#app', {
        content: tryIt.blankExamples(@json($spec)),
        ...@json($config->renderer()->all(except: ['cdn', 'credentials'])),
        @if ($devClient)
        authentication: {
            preferredSecurityScheme: 'serviceToken',
            securitySchemes: {
                serviceToken: {
                    flows: {
                        clientCredentials: {
                            'x-scalar-client-id': @json($devClient['id']),
                            clientSecret: @json($devClient['secret']),
                        },
                    },
                },
            },
        },
        @endif
        onBeforeRequest: ({ requestBuilder }) => {
            requestBuilder.headers.set(CSRF_TOKEN_HEADER_KEY, decodeURIComponent(getCookieValue(CSRF_TOKEN_COOKIE_KEY)))
        },
        customFetch: async (input, init) => {
            const request = await tryIt.fill(new Request(input, init));
            return window.fetch(request, { credentials: @json($config->renderer()->get('credentials', 'include')) })
        }
    })
</script>
</body>
</html>
