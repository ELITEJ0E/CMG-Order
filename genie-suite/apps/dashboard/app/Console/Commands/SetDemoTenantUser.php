<?php

namespace App\Console\Commands;

use App\Actions\DemoTenants\MakeDemoTenantUser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Makes a Demo Tenant's Tenant and user in a Dashboard that signs in locally and can't run DemoTenantSeeder, which
 * needs the generator's core: staging's, where `bin/demo-tenant login` runs it. The password comes on standard input,
 * never as an argument, which `ps` would show:
 *
 *     … | php artisan demo-tenant:user 9001 'Kopi Lane' demo-kopitiam@genie.test
 *
 * Run again, it changes nothing but the password, when it is another one.
 */
#[Signature('demo-tenant:user
    {tenant : The Demo Tenant\'s reserved ID, 9001 and up}
    {name : The Tenant\'s name, its Archetype\'s brand}
    {email : The user\'s email, demo-<name>@genie.test}')]
#[Description('Make a Demo Tenant\'s Tenant and user, with the password on standard input')]
class SetDemoTenantUser extends Command
{
    public function handle(MakeDemoTenantUser $make): int
    {
        $tenantId = filter_var($this->argument('tenant'), FILTER_VALIDATE_INT);
        if ($tenantId === false) {
            $this->components->error("{$this->argument('tenant')} is not a Tenant ID.");

            return self::FAILURE;
        }

        $stdin = $this->input->getStream() ?? STDIN;
        // Without the line's end that `echo` adds. A terminal is refused, as it would show what is typed.
        $password = stream_isatty($stdin) ? '' : (string) preg_replace('/\r?\n\z/', '', (string) stream_get_contents($stdin));
        if ($password === '') {
            $this->components->error('There is no password on standard input: nothing was changed.');

            return self::FAILURE;
        }

        try {
            $user = $make->handle($tenantId, $this->argument('name'), $this->argument('email'), $password, setPassword: true);
        } catch (RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line("The Dashboard has Tenant {$user->tenant_id}, {$this->argument('name')}, and its user {$user->email} (ID {$user->id}) with the password given.");

        return self::SUCCESS;
    }
}
