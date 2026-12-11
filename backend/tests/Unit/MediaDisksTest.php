<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * The photo library disks: public media under MEDIA_URL (not /media, which the old app keeps until the cutover) and a
 * private incoming disk for uploads waiting for processing.
 */
class MediaDisksTest extends TestCase
{
    public function test_media_disks_are_configured(): void
    {
        $this->assertSame('/api-media', config('filesystems.disks.media.url'));
        $this->assertSame('public', config('filesystems.disks.media.visibility'));
        $this->assertTrue(config('filesystems.disks.media.throw'));
        $this->assertFalse(config('filesystems.disks.media-incoming.serve'));
        $this->assertNull(config('filesystems.disks.media-incoming.url'));
    }
}
