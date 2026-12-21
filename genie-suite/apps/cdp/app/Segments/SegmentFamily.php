<?php

namespace App\Segments;

/**
 * What a Prebuilt Segment is about, as `all-segments.html` groups them (HITL 21), in its order. Genie sets each one's in
 * resources/segments/prebuilt.json; a Segment of the Tenant's own has none, and the list reads "Custom", since its
 * rules may mix facts of any family.
 */
enum SegmentFamily: string
{
    case Lifecycle = 'lifecycle';
    case Value = 'value';
    case Rhythm = 'rhythm';
    case OrderChannel = 'order_channel';
    case Location = 'location';
    case Loyalty = 'loyalty';
    case DataQuality = 'data_quality';
}
