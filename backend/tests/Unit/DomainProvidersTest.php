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
}
