<?php

namespace Tests\Feature\Cms;

use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Media\Media;
use App\Domains\Media\MediaSource;
use App\Domains\Media\MediaStatus;

/**
 * Users and photos for the CMS API tests.
 */
trait CmsTestHelpers
{
    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private function editor(): User
    {
        return User::factory()->role(Role::Editor)->create();
    }

    /** Boekhouding has no right "content". */
    private function accountant(): User
    {
        return User::factory()->role(Role::Accounting)->create();
    }

    private function photo(MediaStatus $status = MediaStatus::Ready): Media
    {
        $media = new Media(['title' => 'Kampvuur']);
        $media->source = MediaSource::Upload;
        $media->status = $status;
        $media->variants = [400 => 'ab/foto-400.webp'];
        $media->save();

        return $media;
    }
}
