<?php

namespace App\Customer\Push;

/**
 * Which of Apple's servers an APNs token works with: a development build's token works only with the sandbox.
 */
enum ApnsEnvironment: string
{
    case Production = 'production';
    case Sandbox = 'sandbox';
}
