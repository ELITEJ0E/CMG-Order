<?php

namespace App\Messaging\Whatsapp;

use App\Messaging\GatewayUnavailable;

/**
 * The WhatsApp Business provider behind an adapter (K2b), as SMS and push have theirs. One provider sends for every
 * Tenant, each from its own WhatsApp account. Meta answers later, by the provider's webhooks: a template's review
 * (TemplateReviews) and each message's delivery (WhatsappReports).
 */
interface WhatsappGateway
{
    /** Its key in `WHATSAPP_GATEWAY` and on each record it touched, e.g. `fake`. */
    public function name(): string;

    /** What one delivered message costs, in sen: a message that is not delivered costs nothing. */
    public function ratePerMessage(): string;

    /** How many Members the Tenant's WhatsApp account may message in any 24 hours: Meta's messaging limit. */
    public function dailyLimit(int $tenantId): int;

    /**
     * Submits a template version for Meta's review.
     *
     * @return string the provider's ID for it, which the review names
     *
     * @throws GatewayUnavailable when the provider did not take it
     */
    public function submitTemplate(TemplateSubmission $submission): string;

    /**
     * Sends each message to its phone, from the Tenant's account. A phone the provider refuses on its own is a refused
     * outcome; a request it does not take at all throws, and nothing in it was sent.
     *
     * @param  array<string, OutgoingWhatsapp>  $messages  by the caller's key
     * @return array<string, WhatsappOutcome> by the same keys
     *
     * @throws GatewayUnavailable
     */
    public function send(int $tenantId, array $messages): array;
}
