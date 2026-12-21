<?php

namespace App\Customer\Content;

/**
 * A banner or a pop-up (D6): two kinds of thing, as the prototype's 13 Nov rework has them.
 */
enum ContentKind: string
{
    /** On the Mobile App's homepage, among the others in the order staff set. */
    case Banner = 'banner';

    /** When a Member opens the Mobile App or the Mini Program, one at a time on each. */
    case Popup = 'popup';
}
