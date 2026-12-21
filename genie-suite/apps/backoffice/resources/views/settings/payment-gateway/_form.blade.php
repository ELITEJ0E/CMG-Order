{{--
    Provider + environment + the chosen provider's details.
    $form = [provider, environment, values (plain), hints (secret "•••• 1a2b"), error]
    Fields for every provider are rendered; the script shows only the chosen one.
--}}
@php
    $providers = \Genie\Shared\Payments\PaymentProvider::cases();
    $chosen = $form['provider'];
@endphp

@if ($form['error'])
    <div class="pg-alert err">Saved details couldn't be read: {{ $form['error'] }} Re-enter the secret fields and save.</div>
@endif

<div class="pw-cols pg-split">
<div class="pw-col">
<div>
    <span class="pg-label">Payment provider</span>
    <div class="pg-providers" role="radiogroup" aria-label="Payment provider">
        @foreach ($providers as $p)
            <label class="pg-prov">
                <input type="radio" name="provider" value="{{ $p->value }}" data-pg-provider @checked($chosen === $p->value)>
                <strong>{{ $p->label() }}</strong>
                <span>{{ $p->description() }}</span>
            </label>
        @endforeach
    </div>
</div>

<div class="pg-row">
    <span class="pg-label">Environment</span>
    <div class="pg-env" role="radiogroup" aria-label="Environment">
        <label><input type="radio" name="environment" value="sandbox" data-pg-env @checked($form['environment'] !== 'production')>Sandbox (testing)</label>
        <label><input type="radio" name="environment" value="production" data-pg-env @checked($form['environment'] === 'production')>Production (live)</label>
    </div>
    <p class="pg-env-note" data-pg-env-note></p>
</div>
</div>
<div class="pw-col">

@foreach ($providers as $p)
    <div class="pg-fields" data-pg-fields="{{ $p->value }}" @if ($chosen !== $p->value) hidden @endif>
        <p class="pg-where"><strong>{{ $p->label() }}:</strong> {{ $p->whereToFind() }}</p>
        @foreach ($p->fields() as $f)
            @php
                $name = "credentials[{$p->value}][{$f['key']}]";
                $errKey = "credentials.{$p->value}.{$f['key']}";
                $secret = \Genie\Shared\Payments\PaymentProvider::isSecret($f);
                $hint = $form['hints'][$p->value][$f['key']] ?? '';
                $id = "pg-{$p->value}-{$f['key']}";
            @endphp
            <div class="pg-field @error($errKey) has-error @enderror">
                <label for="{{ $id }}">
                    <span>{{ $f['label'] }} @if ($f['required'])<span class="pg-req" aria-hidden="true">*</span>@endif</span>
                    @if ($secret && $hint !== '')<small>Saved · {{ $hint }}</small>@endif
                </label>
                @if ($f['type'] === 'textarea')
                    <textarea id="{{ $id }}" name="{{ $name }}" autocomplete="off" spellcheck="false"
                              placeholder="{{ $hint !== '' ? 'Leave blank to keep the saved key' : ($f['placeholder'] ?? '') }}"></textarea>
                @else
                    <input id="{{ $id }}" name="{{ $name }}" type="{{ $secret ? 'password' : 'text' }}"
                           autocomplete="{{ $secret ? 'new-password' : 'off' }}" spellcheck="false"
                           value="{{ $secret ? '' : old("credentials.{$p->value}.{$f['key']}", $form['values'][$p->value][$f['key']] ?? '') }}"
                           placeholder="{{ $secret && $hint !== '' ? 'Leave blank to keep the saved value' : ($f['placeholder'] ?? '') }}">
                @endif
                @error($errKey)<p class="pg-ferr">{{ $message }}</p>@enderror
                @if (! empty($f['help']))<p>{{ $f['help'] }}</p>@endif
            </div>
        @endforeach
    </div>
@endforeach
</div>
</div>
