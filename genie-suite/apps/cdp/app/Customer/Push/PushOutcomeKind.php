<?php

namespace App\Customer\Push;

enum PushOutcomeKind: string
{
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Refused = 'refused';
    case Unavailable = 'unavailable';
}
