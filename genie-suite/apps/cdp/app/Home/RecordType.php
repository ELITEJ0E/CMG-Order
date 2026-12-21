<?php

namespace App\Home;

/**
 * The records Jump Back In lists, as the prototype's shell records them (CDP prototype v1.1 `shell.js` `REC`): a
 * Campaign's, an Automation's, a Voucher's and a Segment's page. Each value is its page's route parameter.
 */
enum RecordType: string
{
    case Campaign = 'campaign';
    case Automation = 'automation';
    case Voucher = 'voucher';
    case Segment = 'segment';
}
