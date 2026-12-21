<?php

namespace App\Messaging;

/**
 * How an SMS's characters are sent. iSMS calls them `type` 1 and 2.
 */
enum SmsEncoding: string
{
    case Ascii = 'ascii';
    case Unicode = 'unicode';
}
