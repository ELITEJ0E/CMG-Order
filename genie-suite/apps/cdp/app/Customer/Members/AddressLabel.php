<?php

namespace App\Customer\Members;

/**
 * What a Member calls one of their delivery addresses (HITL 11), as the prototype's.
 */
enum AddressLabel: string
{
    case Home = 'home';
    case Work = 'work';
    case Other = 'other';
}
