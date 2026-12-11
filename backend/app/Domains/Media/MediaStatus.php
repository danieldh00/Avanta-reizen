<?php

namespace App\Domains\Media;

/**
 * Where a photo is in its life: an upload waits for the queue job that makes the variants.
 */
enum MediaStatus: string
{
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';
}
