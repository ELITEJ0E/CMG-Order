<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * `php artisan business:link-tenant` names a business's Tenant in Genie's CDP: one
 * Tenant per business, moved from another only with --force.
 */
class LinkBusinessTenantTest extends TestCase
{
    use RefreshDatabase;

    private Business $hungry;

    private Business $other;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cdp.url' => 'http://cdp.test', 'cdp.token_url' => 'http://keycloak.test/token']);
        // A linked business's payload reads its Tenant's programme (`customers.redeem`).
        Http::fake([
            'http://keycloak.test/token' => Http::response(['access_token' => 'svc-token', 'expires_in' => 300]),
            'http://cdp.test/api/v1/consumer/loyalty/programme' => Http::response(['points_to_cash' => null]),
        ]);

        $this->hungry = $this->business('Hungry House', 'hungry-house');
        $this->other = $this->business('Other House', 'other-house');
    }

    public function test_it_links_a_business_to_its_tenant_by_slug(): void
    {
        $this->artisan('business:link-tenant', ['business' => 'hungry-house', 'tenant-id' => '3'])
            ->expectsOutput('Linked "Hungry House" (hungry-house) to Tenant 3.')
            ->assertSuccessful();

        $this->assertSame('3', $this->tenantOf($this->hungry));
        $this->getJson('/api/v1/businesses/hungry-house')->assertJsonPath('data.customers.cdp', true);
        $this->getJson('/api/v1/businesses/other-house')->assertJsonPath('data.customers.cdp', false);
    }

    public function test_it_finds_a_business_by_id_and_says_what_it_replaces(): void
    {
        $this->link($this->hungry, 3);

        $this->artisan('business:link-tenant', ['business' => (string) $this->hungry->id, 'tenant-id' => '9'])
            ->expectsOutput('Linked "Hungry House" (hungry-house) to Tenant 9 (was Tenant 3).')
            ->assertSuccessful();

        $this->assertSame('9', $this->tenantOf($this->hungry));
    }

    public function test_linking_the_same_tenant_again_changes_nothing(): void
    {
        $this->link($this->hungry, 3);

        $this->artisan('business:link-tenant', ['business' => 'hungry-house', 'tenant-id' => '3'])
            ->expectsOutput('"Hungry House" (hungry-house) is already linked to Tenant 3.')
            ->assertSuccessful();
    }

    public function test_it_refuses_a_tenant_another_business_has(): void
    {
        $this->link($this->other, 3);

        $this->artisan('business:link-tenant', ['business' => 'hungry-house', 'tenant-id' => '3'])
            ->expectsOutput('Tenant 3 is linked to "Other House" (other-house). Nothing changed. Use --force to move it to "Hungry House" (hungry-house).')
            ->assertFailed();

        $this->assertNull($this->tenantOf($this->hungry));
        $this->assertSame('3', $this->tenantOf($this->other));
    }

    public function test_force_moves_the_tenant_from_the_business_that_has_it(): void
    {
        $this->link($this->other, 3);

        $this->artisan('business:link-tenant', ['business' => 'hungry-house', 'tenant-id' => '3', '--force' => true])
            ->expectsOutput('Moved Tenant 3 from "Other House" (other-house), which is no longer on the CDP.')
            ->expectsOutput('Linked "Hungry House" (hungry-house) to Tenant 3.')
            ->assertSuccessful();

        $this->assertSame('3', $this->tenantOf($this->hungry));
        $this->assertNull($this->tenantOf($this->other));
    }

    public function test_a_deleted_business_still_holds_its_tenant_until_it_is_moved(): void
    {
        $this->link($this->other, 3);
        $this->other->delete();

        $this->artisan('business:link-tenant', ['business' => 'hungry-house', 'tenant-id' => '3'])
            ->expectsOutput('Tenant 3 is linked to "Other House" (other-house) [deleted]. Nothing changed. Use --force to move it to "Hungry House" (hungry-house).')
            ->assertFailed();

        $this->artisan('business:link-tenant', ['business' => 'hungry-house', 'tenant-id' => '3', '--force' => true])
            ->assertSuccessful();
        $this->assertSame('3', $this->tenantOf($this->hungry));
        $this->assertNull($this->tenantOf($this->other));

        $this->artisan('business:link-tenant', ['business' => 'other-house', 'tenant-id' => '4'])
            ->expectsOutput('"Other House" (other-house) [deleted] is deleted: restore it before linking it.')
            ->assertFailed();
    }

    public function test_unlink_takes_the_business_off_the_cdp(): void
    {
        $this->link($this->hungry, 3);

        $this->artisan('business:link-tenant', ['business' => 'hungry-house', '--unlink' => true])
            ->expectsOutput('Unlinked "Hungry House" (hungry-house) from Tenant 3: it is no longer on the CDP.')
            ->assertSuccessful();

        $this->assertNull($this->tenantOf($this->hungry));
        $this->getJson('/api/v1/businesses/hungry-house')->assertJsonPath('data.customers.cdp', false);

        $this->artisan('business:link-tenant', ['business' => 'hungry-house', '--unlink' => true])
            ->expectsOutput('"Hungry House" (hungry-house) is not linked to a Tenant.')
            ->assertSuccessful();
    }

    public function test_it_refuses_an_unknown_business(): void
    {
        $this->artisan('business:link-tenant', ['business' => 'nowhere', 'tenant-id' => '3'])
            ->expectsOutput('No business with slug or id "nowhere".')
            ->assertFailed();

        $this->artisan('business:link-tenant', ['business' => '999', '--unlink' => true])
            ->expectsOutput('No business with slug or id "999".')
            ->assertFailed();
    }

    public function test_it_refuses_a_missing_or_malformed_tenant_id(): void
    {
        foreach ([[], ['tenant-id' => 'abc'], ['tenant-id' => '0'], ['tenant-id' => '-3']] as $tenant) {
            $this->artisan('business:link-tenant', ['business' => 'hungry-house'] + $tenant)
                ->expectsOutput('Give the CDP Tenant ID (a positive whole number), or --unlink.')
                ->assertFailed();
        }

        $this->artisan('business:link-tenant', ['business' => 'hungry-house', 'tenant-id' => '3', '--unlink' => true])
            ->expectsOutput('Give a Tenant ID or --unlink, not both.')
            ->assertFailed();

        $this->assertNull($this->tenantOf($this->hungry));
    }

    private function business(string $name, string $slug): Business
    {
        return Business::query()->forceCreate(['owner_id' => User::factory()->create()->id, 'name' => $name, 'slug' => $slug]);
    }

    private function link(Business $business, int $tenant): void
    {
        $business->forceFill(['tenant_id' => $tenant])->save();
    }

    private function tenantOf(Business $business): ?string
    {
        $tenant = Business::withTrashed()->whereKey($business->id)->value('tenant_id');

        return $tenant === null ? null : (string) $tenant;
    }
}
