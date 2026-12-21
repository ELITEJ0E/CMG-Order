<?php

namespace App\Sync;

/**
 * What became of a command the server took (App\Models\DeviceCommand): both use its sequence number.
 */
enum CommandStatus: string
{
    case Accepted = 'accepted';
    case Rejected = 'rejected';
}
