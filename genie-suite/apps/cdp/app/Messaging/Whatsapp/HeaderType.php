<?php

namespace App\Messaging\Whatsapp;

/**
 * What sits above a template's text: nothing, a line of text (one blank at most), or an image.
 */
enum HeaderType: string
{
    case None = 'none';
    case Text = 'text';
    case Image = 'image';
}
