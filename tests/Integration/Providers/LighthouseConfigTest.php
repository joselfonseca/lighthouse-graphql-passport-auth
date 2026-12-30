<?php

namespace Joselfonseca\LighthouseGraphQLPassport\Tests\Integration\Providers;

use Joselfonseca\LighthouseGraphQLPassport\Providers\LighthouseGraphQLPassportServiceProvider;
use Joselfonseca\LighthouseGraphQLPassport\Tests\TestCase;
use Nuwave\Lighthouse\Schema\DirectiveLocator;

class LighthouseConfigTest extends TestCase
{
    /**
     * Laravel registers discovered packages in alphabetical order, so in an
     * application this package comes before Lighthouse.
     */
    protected function getPackageProviders($app)
    {
        return array_unique([
            LighthouseGraphQLPassportServiceProvider::class,
            ...parent::getPackageProviders($app),
        ]);
    }

    public function test_it_keeps_the_default_namespaces_of_lighthouse()
    {
        $defaults = require __DIR__.'/../../../vendor/nuwave/lighthouse/src/lighthouse.php';

        $this->assertSame($defaults['namespaces'], config('lighthouse.namespaces'));
    }

    public function test_it_registers_the_auth_directives()
    {
        $this->assertContains('Nuwave\\Lighthouse\\Auth', app(DirectiveLocator::class)->namespaces());
    }
}
