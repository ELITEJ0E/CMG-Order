<?php

namespace App\Broadcasting\Whatsapp;

use App\Tenancy\CurrentTenant;
use LogicException;

/**
 * Applies Meta's review of a submitted template version (K2b). A review names only the provider's ID, so the version
 * is found across Tenants first, then updated as its Tenant. Only a waiting version is judged, once: a review that
 * comes again, or late, changes nothing.
 */
final class TemplateReviews
{
    /**
     * @return bool whether a version had that ID
     */
    public function apply(string $gateway, string $providerId, TemplateStatus $status, ?string $rejection = null): bool
    {
        if (! in_array($status, [TemplateStatus::Approved, TemplateStatus::Rejected], true)) {
            throw new LogicException('Meta approves or rejects a template.');
        }

        // The only lookup without a current Tenant: the review says nothing else about whose template it was.
        $tenantId = WhatsappTemplateVersion::query()->withoutGlobalScope('tenant')
            ->where('gateway', $gateway)->where('provider_id', $providerId)
            ->value('tenant_id');

        if ($tenantId === null) {
            return false;
        }

        CurrentTenant::run((int) $tenantId, function () use ($gateway, $providerId, $status, $rejection): void {
            WhatsappTemplateVersion::query()
                ->where('gateway', $gateway)->where('provider_id', $providerId)
                ->where('status', TemplateStatus::Waiting->value)
                ->update([
                    'status' => $status->value,
                    'rejection' => $status === TemplateStatus::Rejected ? mb_substr((string) ($rejection ?: __('Meta gave no reason.')), 0, 500) : null,
                    'reviewed_at' => now(),
                    'updated_at' => now(),
                ]);
        });

        return true;
    }
}
