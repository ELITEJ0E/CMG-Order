<?php

namespace App\Messaging\Whatsapp;

/**
 * Meta's kind of template, which sets what it may say and what it costs: a promotion filed as Utility is rejected.
 */
enum TemplateCategory: string
{
    case Marketing = 'marketing';
    case Utility = 'utility';
}
