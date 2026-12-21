<?php

use App\Actions\DemoTenants\MakeDemoTenantUser;
use App\Models\Tenant;
use App\Models\User;
use Genie\TenantGenerator\Core\Registry\Registry;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

uses(RefreshDatabase::class);

const DEMO_USER_PASSWORD = 'de"mo\\pa&ss ${y}\'%d';

/**
 * Runs demo-tenant:user with $password on its standard input.
 *
 * @return array{int, string} its exit code and its output
 */
function demoTenantUser(string $password = DEMO_USER_PASSWORD, string $tenant = '9003', string $name = 'Hungry House', string $email = 'demo-hungry-house@genie.test'): array
{
    $stdin = fopen('php://memory', 'r+');
    fwrite($stdin, $password);
    rewind($stdin);
    $input = new ArrayInput(['command' => 'demo-tenant:user', 'tenant' => $tenant, 'name' => $name, 'email' => $email]);
    $input->setStream($stdin);
    $output = new BufferedOutput;

    return [app(Kernel::class)->handle($input, $output), $output->fetch()];
}

/** @return array<string, mixed> every Tenant and user, passwords included, and the last ID the Tenants' sequence gave */
function demoTenantRows(): array
{
    return [
        'tenants' => Tenant::query()->orderBy('id')->get()->toArray(),
        'users' => User::query()->orderBy('id')->get()->makeVisible('password')->toArray(),
        'sequence' => DB::scalar("select pg_sequence_last_value(pg_get_serial_sequence('tenants', 'id')::regclass)"),
    ];
}

test('it makes the Tenant with its reserved ID, the sequence untouched, and a user who can sign in', function () {
    // The real Hungry House has the same name and another ID.
    $real = Tenant::factory()->create(['tenant_name' => 'Hungry House']);
    $sequence = demoTenantRows()['sequence'];

    [$code, $output] = demoTenantUser();

    $user = User::query()->where('email', 'demo-hungry-house@genie.test')->sole();
    expect($code)->toBe(0)
        ->and($output)->toContain('Tenant 9003, Hungry House')->toContain('demo-hungry-house@genie.test')->not->toContain(DEMO_USER_PASSWORD)
        ->and(Tenant::query()->find(9003)->only(['tenant_name', 'tenant_status']))->toBe(['tenant_name' => 'Hungry House', 'tenant_status' => 'active'])
        ->and($user->only(['tenant_id', 'name']))->toBe(['tenant_id' => 9003, 'name' => 'Hungry House Demo'])
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check(DEMO_USER_PASSWORD, $user->password))->toBeTrue()
        ->and(demoTenantRows()['sequence'])->toBe($sequence)
        ->and(Tenant::factory()->create()->id)->toBe($real->id + 1);
});

test('run again it changes nothing, and with another password it sets only that', function () {
    demoTenantUser();
    $before = demoTenantRows();

    // As `echo` gives it: the line's end is not part of the password.
    expect(demoTenantUser(DEMO_USER_PASSWORD."\n")[0])->toBe(0)
        ->and(demoTenantRows())->toBe($before);

    expect(demoTenantUser('another')[0])->toBe(0);
    $user = User::query()->where('email', 'demo-hungry-house@genie.test')->sole();
    expect(Hash::check('another', $user->password))->toBeTrue()
        ->and($user->id)->toBe($before['users'][0]['id'])
        ->and(demoTenantRows()['tenants'])->toBe($before['tenants']);
});

test('it refuses, changing nothing', function (string $message, callable $arrange, array $arguments) {
    $arrange();
    $before = demoTenantRows();

    [$code, $output] = demoTenantUser(...$arguments);

    expect($code)->toBe(1)
        ->and(preg_replace('/\s+/', ' ', $output))->toContain($message)
        ->and(demoTenantRows())->toBe($before);
})->with([
    'a Tenant with another name' => [
        'Tenant 9003 in the Dashboard is Real Restaurant, not the Demo Tenant Hungry House',
        fn () => (new Tenant)->forceFill(['id' => 9003, 'tenant_name' => 'Real Restaurant', 'tenant_status' => 'active'])->save(),
        [],
    ],
    'a user of another Tenant' => [
        'demo-hungry-house@genie.test is a user of Tenant ',
        fn () => User::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'email' => 'demo-hungry-house@genie.test']),
        [],
    ],
    'a Tenant ID below 9001' => ['Tenant 3 is not a Demo Tenant', fn () => null, ['tenant' => '3']],
    'a Tenant ID that is not a number' => ['not a Tenant ID', fn () => null, ['tenant' => '9003x']],
    'no password' => ['no password', fn () => null, ['password' => "\n"]],
    'production' => ['never made in production', fn () => app()->detectEnvironment(fn (): string => 'production'), []],
]);

test('it uses nothing of the generator\'s core, which staging\'s image leaves out, and agrees with it', function () {
    foreach ([app_path('Actions/DemoTenants/MakeDemoTenantUser.php'), app_path('Console/Commands/SetDemoTenantUser.php')] as $file) {
        expect(File::get($file))->not->toContain('use Genie\\TenantGenerator')->not->toContain('DemoTenantSeeder;');
    }
    expect(MakeDemoTenantUser::FIRST_TENANT_ID)->toBe(Registry::FIRST_TENANT_ID);
});
