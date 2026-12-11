<?php

namespace Tests\Unit;

use App\Support\DomainRoutes;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class DomainRoutesTest extends TestCase
{
    public function test_finds_route_files_of_all_domains_in_order(): void
    {
        $root = sys_get_temp_dir().'/domain-routes-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($root.'/Beta');
        File::ensureDirectoryExists($root.'/Alpha');
        File::put($root.'/Beta/beta-routes.php', '<?php');
        File::put($root.'/Alpha/alpha-routes.php', '<?php');
        File::put($root.'/Alpha/AlphaController.php', '<?php');

        $this->assertSame([$root.'/Alpha/alpha-routes.php', $root.'/Beta/beta-routes.php'], DomainRoutes::files($root));

        File::deleteDirectory($root);
    }

    public function test_missing_directory_gives_no_files(): void
    {
        $this->assertSame([], DomainRoutes::files('/does/not/exist'));
    }
}
