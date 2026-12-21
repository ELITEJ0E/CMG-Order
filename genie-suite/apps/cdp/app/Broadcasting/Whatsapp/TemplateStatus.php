<?php

namespace App\Broadcasting\Whatsapp;

/**
 * Where one version of a template stands with Meta.
 */
enum TemplateStatus: string
{
    /** Saved by staff, not submitted: the only status in which it can change. */
    case Draft = 'draft';
    /** Submitted; Meta is reviewing it, usually within 24 hours. */
    case Waiting = 'waiting';
    /** Meta approved it: Campaigns can send it. */
    case Approved = 'approved';
    /** Meta refused it, with its reason. */
    case Rejected = 'rejected';
}
