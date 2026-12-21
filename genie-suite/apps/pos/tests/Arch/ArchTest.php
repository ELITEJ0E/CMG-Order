<?php

arch('no debugging is left in the code')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('the environment is read only in config/, so a cached config holds all of it')
    ->expect('env')
    ->not->toBeUsed();

// The plain-PHP rules (money, pricing, state machines) live in App\Domain, so a client in any language can copy them
// against the same JSON cases (resources/contracts/rules).
arch('the domain rules know nothing of Laravel')
    ->expect('App\Domain')
    ->not->toUse('Illuminate');
