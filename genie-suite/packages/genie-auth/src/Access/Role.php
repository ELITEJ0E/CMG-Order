<?php

namespace Genie\Auth\Access;

/**
 * The fixed role catalogue shared by the Dashboard (SaaS and self-hosted) and the CDP.
 *
 * Each value is "<product>:<client role>". Keycloak carries only the client role name, on the product's client.
 */
enum Role: string
{
    case DashboardAdmin = 'dashboard:admin';
    case DashboardViewer = 'dashboard:viewer';

    case CdpAdmin = 'cdp:admin';
    case CdpMarketer = 'cdp:marketer';
    case CdpSupport = 'cdp:support';
    case CdpAnalyst = 'cdp:analyst';

    public function product(): Product
    {
        return Product::from(explode(':', $this->value, 2)[0]);
    }

    /**
     * The role's name among its product client's roles in Keycloak.
     */
    public function clientRole(): string
    {
        return explode(':', $this->value, 2)[1];
    }

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::DashboardAdmin => [Permission::ViewDashboard, Permission::AdministerDashboard, Permission::ExportDashboard],
            self::DashboardViewer => [Permission::ViewDashboard, Permission::ExportDashboard],
            self::CdpAdmin => [
                Permission::ViewCdp,
                Permission::ViewMemberPersonalData,
                Permission::ExportMembers,
                Permission::EditMembers,
                Permission::DeleteMembers,
                Permission::ImportMembers,
                Permission::BuildSegments,
                Permission::SendBroadcasts,
                Permission::ManageVouchersAndRewards,
                Permission::ManageCampaigns,
                Permission::AdjustPoints,
                Permission::ConfigureLoyalty,
            ],
            self::CdpMarketer => [
                Permission::ViewCdp,
                Permission::BuildSegments,
                Permission::SendBroadcasts,
                Permission::ManageVouchersAndRewards,
                Permission::ManageCampaigns,
                Permission::ConfigureLoyalty,
            ],
            self::CdpSupport => [Permission::ViewCdp, Permission::ViewMemberPersonalData, Permission::EditMembers, Permission::AdjustPoints],
            self::CdpAnalyst => [Permission::ViewCdp],
        };
    }

    public function grants(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::DashboardAdmin, self::CdpAdmin => 'Admin',
            self::DashboardViewer => 'Viewer',
            self::CdpMarketer => 'Marketer',
            self::CdpSupport => 'Support',
            self::CdpAnalyst => 'Analyst',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::DashboardAdmin => 'View and administer the Dashboard.',
            self::DashboardViewer => 'View reports, chat and insights.',
            self::CdpAdmin => 'Everything in the CDP, including exporting Members.',
            self::CdpMarketer => 'Segments, broadcasts, vouchers, rewards, campaigns and the loyalty programme. No personal data.',
            self::CdpSupport => 'View personal data, edit Members and adjust points.',
            self::CdpAnalyst => 'Aggregate analytics only.',
        };
    }

    /**
     * The catalogue roles among a user's client roles on one product's client. Unknown names are ignored.
     *
     * @param  list<string>  $clientRoles
     * @return list<self>
     */
    public static function fromClientRoles(Product $product, array $clientRoles): array
    {
        return array_values(array_filter(
            $product->roles(),
            fn (self $role): bool => in_array($role->clientRole(), $clientRoles, true),
        ));
    }
}
