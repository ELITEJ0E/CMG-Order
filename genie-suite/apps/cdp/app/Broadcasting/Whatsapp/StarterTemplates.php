<?php

namespace App\Broadcasting\Whatsapp;

use App\Broadcasting\BroadcastText;
use App\Messaging\Whatsapp\TemplateLanguage;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

/**
 * Gives a Tenant Beely's starter WhatsApp templates (HITL 109, CP-41): each one it has never had, as a draft from
 * Beely, then every starter draft submitted to Meta on the Tenant's WhatsApp account through the gateway, so a new
 * Tenant can send WhatsApp once Meta approves them. A starter is had once: one staff archived, or a template of
 * theirs with its name, is not given again. A draft the provider did not take is submitted on the next run
 * (`whatsapp:provide-starters`, on deploy) or when staff submit it. Running it again changes nothing.
 */
final readonly class StarterTemplates
{
    public function __construct(private WhatsappTemplates $templates) {}

    /**
     * @return array{added: int, submitted: int}
     */
    public function provide(int $tenantId): array
    {
        return CurrentTenant::run($tenantId, function () use ($tenantId): array {
            $added = DB::transaction(function () use ($tenantId): int {
                // One run at a time for the Tenant, so a starter is never added twice.
                Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
                $had = WhatsappTemplate::query()->pluck('meta_name')->all();
                $brand = BroadcastText::brand();
                $added = 0;

                foreach (StarterTemplate::cases() as $starter) {
                    if (! in_array($starter->metaName(), $had, true)) {
                        $template = WhatsappTemplate::query()->create(['name' => $starter->title(), 'meta_name' => $starter->metaName(), 'language' => TemplateLanguage::English]);
                        $template->versions()->create(['number' => 1, ...$starter->content($brand)->columns(), 'status' => TemplateStatus::Draft]);
                        $added++;
                    }
                }

                return $added;
            });

            $starters = WhatsappTemplate::query()->active()->whereNull('created_by')
                ->whereIn('meta_name', array_map(fn (StarterTemplate $starter): string => $starter->metaName(), StarterTemplate::cases()))
                ->with('latest')->orderBy('id')->get();
            $submitted = 0;

            foreach ($starters as $template) {
                $submitted += (int) $this->templates->submitStarter($template);
            }

            return ['added' => $added, 'submitted' => $submitted];
        });
    }
}
