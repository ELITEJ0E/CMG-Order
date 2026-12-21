<?php

declare(strict_types=1);

it('fails on a tampered Demo Tenant, listing the reasons', function (): void {
    $out = tempPath();
    $this->artisan('generate', ['--anchor' => '2026-11-30', '--days' => 2, '--out' => $out])->assertExitCode(0);
    $orders = file_get_contents("{$out}/orders.jsonl");
    file_put_contents("{$out}/orders.jsonl", preg_replace('/"collected":(\d+)/', '"collected":1', $orders, 1));

    $this->artisan('verify', ['dir' => $out])
        ->expectsOutputToContain('is not a valid Demo Tenant')
        ->expectsOutputToContain('orders.jsonl: sha256')
        ->assertExitCode(1);
});

it('fails on a directory that holds no Demo Tenant', function (): void {
    $out = tempPath();
    mkdir($out);

    $this->artisan('verify', ['dir' => $out])
        ->expectsOutputToContain('No manifest.json')
        ->assertExitCode(1);
});
