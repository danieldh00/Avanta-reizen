<?php

namespace Tests\Unit;

use App\Domains\Identity\IdentityServiceProvider;
use App\Support\DomainProviders;
use PHPUnit\Framework\TestCase;

class DomainProvidersTest extends TestCase
{
    public function test_it_finds_the_service_providers_of_the_domains(): void
    {
        $providers = DomainProviders::discover(dirname(__DIR__, 2).'/app/Domains');

        $this->assertContains(IdentityServiceProvider::class, $providers);
        $this->assertSame([], DomainProviders::discover('/does/not/exist'));
    }

    public function test_it_refuses_a_provider_file_without_its_class(): void
    {
        $domains = sys_get_temp_dir().'/domain-providers-'.bin2hex(random_bytes(4));
        mkdir($domains.'/Broken', 0700, true);
        file_put_contents($domains.'/Broken/BrokenServiceProvider.php', "<?php\n");

        try {
            $this->expectException(\LogicException::class);
            $this->expectExceptionMessage('BrokenServiceProvider');
            DomainProviders::discover($domains);
        } finally {
            unlink($domains.'/Broken/BrokenServiceProvider.php');
            rmdir($domains.'/Broken');
            rmdir($domains);
        }
    }
}
