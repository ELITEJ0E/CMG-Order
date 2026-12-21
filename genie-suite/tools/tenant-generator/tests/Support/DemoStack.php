<?php

declare(strict_types=1);

namespace Tests\Support;

use Symfony\Component\Process\Process;

/**
 * A made-up checkout on one of the two stacks, where bin/demo-tenant runs as it is: a copy of the script beside links to
 * this repo's generator and realm files, with a fake `docker` (Fixtures/fake-docker.py) that keeps a realm in a file. So
 * no container, database or Keycloak is reached. The Demos are the Registry's own, whose logins RegistryRealmTest holds
 * to the realm files.
 */
final class DemoStack
{
    /** Passwords with every character that JSON or bash could trip on. */
    public const ADMIN_PASSWORD = 'adm"in\\pa&ss $x\'%s';

    public const DEMO_PASSWORD = 'de"mo\\pa&ss ${y}\'%d';

    public string $root;

    private string $home;

    public string $output = '';

    public function __construct(private readonly string $stack)
    {
        $repo = dirname(base_path(), 2);
        $this->root = sys_get_temp_dir().'/demo-stack-test-'.bin2hex(random_bytes(6));
        $this->home = "{$this->root}/fake";
        foreach (['bin', 'fake', 'path', 'tools', 'infra/docker', 'apps/cdp', 'apps/dashboard', 'data-pipeline/tenants'] as $directory) {
            mkdir("{$this->root}/{$directory}", recursive: true);
        }
        copy("{$repo}/bin/demo-tenant", "{$this->root}/bin/demo-tenant");
        copy("{$repo}/demo-tenants.yaml", "{$this->root}/demo-tenants.yaml");
        foreach (['kopitiam', 'hungry_house'] as $slug) {
            copy("{$repo}/data-pipeline/tenants/{$slug}.toml", "{$this->root}/data-pipeline/tenants/{$slug}.toml");
        }
        symlink("{$repo}/tools/tenant-generator", "{$this->root}/tools/tenant-generator");
        symlink("{$repo}/infra/keycloak", "{$this->root}/infra/keycloak");
        symlink("{$repo}/infra/staging", "{$this->root}/infra/staging");
        file_put_contents("{$this->root}/infra/docker/.env", "WAREHOUSE_POOL_1_DATABASE=genie_analytics\nSTAGING_HOST=staging.test\n");
        foreach (['apps/cdp/.env', 'apps/cdp/.env.staging', 'apps/dashboard/.env'] as $file) {
            touch("{$this->root}/{$file}");
        }

        $fake = base_path('tests/Fixtures/fake-docker.py');
        $this->executable('path/docker', "#!/bin/sh\nexec python3 -I -S '{$fake}' docker \"\$@\"\n");
        $this->executable('path/uv', "#!/bin/sh\nexit 0\n");
        $this->executable('fake/kcadm.sh', "#!/bin/sh\nexec python3 -I -S '{$fake}' kcadm \"\$@\"\n");
        $this->json('container.json', ['KC_BOOTSTRAP_ADMIN_USERNAME' => 'admin', 'KC_BOOTSTRAP_ADMIN_PASSWORD' => self::ADMIN_PASSWORD]
            + ($stack === 'compose' ? ['DEMO_TENANT_PASSWORD' => self::DEMO_PASSWORD] : []));
        $this->setRealm([
            'users' => [], 'organizations' => [], 'roles' => (object) [], 'members' => (object) [],
            'clients' => ['cdp' => ['admin', 'analyst']] + ($stack === 'dev' ? ['dashboard' => ['admin', 'viewer']] : []),
        ]);
    }

    public function remove(): void
    {
        // rm doesn't follow the links into the repo.
        (new Process(['rm', '-rf', $this->root]))->mustRun();
    }

    /** Runs bin/demo-tenant with $arguments on the stack; returns its exit code, its output in $output. */
    public function run(array $arguments, ?string $answer = null): int
    {
        $process = new Process(
            ['bash', "{$this->root}/bin/demo-tenant", ...$arguments, '--stack', $this->stack],
            env: ['PATH' => "{$this->root}/path:".getenv('PATH'), 'FAKE_DOCKER' => $this->home, 'FAKE_CHECKOUT' => $this->root],
            input: $answer ?? '',
            timeout: 60,
        );
        $process->run();
        $this->output = $process->getOutput().$process->getErrorOutput();

        return (int) $process->getExitCode();
    }

    /** @return array<string, mixed> */
    public function realm(): array
    {
        return json_decode((string) file_get_contents("{$this->home}/realm.json"), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $realm */
    public function setRealm(array $realm): void
    {
        $this->json('realm.json', $realm);
    }

    /** Puts each Demo's whole login in the realm, as `login` leaves it on dev (DemoLoginTest shows it does). */
    public function complete(string ...$demos): void
    {
        $source = json_decode((string) file_get_contents("{$this->root}/infra/keycloak/realm-genie.json"), true);
        $complete = ['users' => [], 'roles' => [], 'organizations' => [], 'members' => []];
        foreach ($demos ?: ['kopitiam'] as $number => $name) {
            $user = array_column($source['users'], null, 'username')["demo-{$name}@genie.test"];
            $organization = collect($source['organizations'])
                ->sole(fn (array $organization): bool => in_array($user['username'], array_column($organization['members'] ?? [], 'username'), true));
            [$userId, $organizationId] = $number === 0 ? ['the-user', 'the-organization'] : ["user-{$number}", "organization-{$number}"];
            $complete['users'][] = ['id' => $userId] + array_diff_key($user, ['clientRoles' => 1]);
            $complete['roles'][$userId] = $user['clientRoles'];
            $complete['organizations'][] = ['id' => $organizationId] + array_diff_key($organization, ['members' => 1]);
            $complete['members'][$organizationId] = [$userId];
        }
        $this->changeRealm(fn (array $realm): array => $complete + $realm);
    }

    /** @param list<string> $services the Compose services that don't run */
    public function stop(array $services): void
    {
        file_put_contents("{$this->home}/stopped.txt", implode("\n", $services));
    }

    /** @return list<array{arguments: list<string>, password: string}> what the Dashboard's demo-tenant:user was given, each time */
    public function dashboardUsers(): array
    {
        $file = "{$this->home}/dashboard.jsonl";

        return is_file($file) ? array_map(fn (string $line): array => json_decode($line, true), file($file)) : [];
    }

    /** Sets the Demo's password in the container's environment. */
    public function setDemoPassword(string $password): void
    {
        $container = json_decode((string) file_get_contents("{$this->home}/container.json"), true, flags: JSON_THROW_ON_ERROR);
        $this->json('container.json', ['DEMO_TENANT_PASSWORD' => $password] + $container);
    }

    /** @param callable(array<string, mixed>): array<string, mixed> $change */
    public function changeRealm(callable $change): void
    {
        $realm = $change($this->realm());
        foreach (['roles', 'members'] as $map) {
            $realm[$map] = (object) $realm[$map];
        }
        $this->setRealm($realm);
    }

    /** @return list<string> what was written to Keycloak since the last call, in order */
    public function writes(): array
    {
        $file = "{$this->home}/writes.txt";
        $writes = is_file($file) ? array_map(trim(...), file($file)) : [];
        @unlink($file);

        return $writes;
    }

    /** Every command's arguments so far, decoded, one per line. */
    public function arguments(): string
    {
        $file = "{$this->home}/arguments.jsonl";
        $lines = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [];

        return implode("\n", array_map(fn (string $line): string => implode(' ', json_decode($line, true)), $lines));
    }

    private function executable(string $path, string $contents): void
    {
        file_put_contents("{$this->root}/{$path}", $contents);
        chmod("{$this->root}/{$path}", 0755);
    }

    /** @param array<string, mixed> $value */
    private function json(string $file, array $value): void
    {
        file_put_contents("{$this->home}/{$file}", json_encode($value, JSON_THROW_ON_ERROR));
    }
}
