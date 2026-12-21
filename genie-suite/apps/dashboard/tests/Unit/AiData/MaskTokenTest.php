<?php

use App\Services\AiData\EntityKind;
use App\Services\AiData\MaskToken;

// Expected tokens computed outside PHP, with Python's hmac:
// kind + '_' + hmac.new(key, f'{tenant}|{kind}|{id}', sha256).hexdigest()[:12]
const MASK_TOKEN_TEST_KEY = 'mask-token-test-key-32-bytes!!!!';

test('an outlet token is its kind and 12 hex of an HMAC over the Tenant, kind and id', function () {
    $tokens = new MaskToken(MASK_TOKEN_TEST_KEY);

    expect($tokens->for(3, EntityKind::Outlet, '140001'))->toBe('outlet_954701a044d4')
        ->and($tokens->for(3, EntityKind::Product, 'SKU-77'))->toBe('product_56aacd018283');
});

test('the same outlet id in another Tenant has another token', function () {
    $tokens = new MaskToken(MASK_TOKEN_TEST_KEY);

    expect($tokens->for(4, EntityKind::Outlet, '140001'))->toBe('outlet_e774756c4c59');
});
