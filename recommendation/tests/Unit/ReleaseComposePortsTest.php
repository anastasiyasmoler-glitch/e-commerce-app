<?php

namespace Tests\Unit;

use Tests\TestCase;

class ReleaseComposePortsTest extends TestCase
{
    public function test_release_compose_resets_host_ports_for_internal_services(): void
    {
        $path = dirname(__DIR__, 2).'/docker-compose.release.yml';
        $this->assertFileExists($path);

        $contents = (string) file_get_contents($path);

        foreach (['postgres:', 'qdrant:', 'nginx:'] as $service) {
            $this->assertStringContainsString($service, $contents, "Expected {$service} in release compose overlay.");
        }

        $this->assertSame(
            3,
            substr_count($contents, 'ports: !reset []'),
            'Release overlay must reset published ports for postgres, qdrant, and nginx.',
        );
    }
}
