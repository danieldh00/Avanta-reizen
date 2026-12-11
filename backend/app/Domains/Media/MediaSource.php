<?php

namespace App\Domains\Media;

/**
 * How a photo entered the library: uploaded in the CRM or imported from the old WordPress site.
 */
enum MediaSource: string
{
    case Upload = 'upload';
    case Import = 'import';
}
