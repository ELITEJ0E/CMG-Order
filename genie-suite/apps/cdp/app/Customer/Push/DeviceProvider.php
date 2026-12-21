<?php

namespace App\Customer\Push;

/**
 * Which provider a phone's token is for (slice 9c, D21). Android's is always FCM's; an iPhone's is FCM's when the app
 * uses Firebase's SDK on iOS, or Apple's own (APNs) when it does not.
 */
enum DeviceProvider: string
{
    case Fcm = 'fcm';
    case Apns = 'apns';
}
