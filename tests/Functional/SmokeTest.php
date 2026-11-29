<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class SmokeTest extends ApiTestCase
{
    public function testHealthEndpoints(): void
    {
        $this->client->request('GET', '/-/health-check/liveness');
        self::assertResponseIsSuccessful();
        self::assertSame('OK', $this->client->getResponse()->getContent());

        $this->client->request('GET', '/-/health-check/readiness');
        self::assertResponseIsSuccessful();
        self::assertSame('OK', $this->client->getResponse()->getContent());
    }

    public function testIndexPageHasCsp(): void
    {
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        $csp = (string) $this->client->getResponse()->headers->get('Content-Security-Policy');
        self::assertStringContainsString("default-src 'self'", $csp);
        self::assertStringContainsString("script-src 'self'", $csp);
        self::assertStringContainsString("frame-ancestors 'none'", $csp);
    }

    public function testAnonymousCanReadState(): void
    {
        $this->putDoc('games', 'klasika', ['id' => 'klasika', 'name' => 'Klasika']);

        $state = $this->state();

        self::assertTrue($state['full']);
        self::assertNull($state['me']);
        self::assertSame('Klasika', self::docIn($state, 'games', 'klasika')['name'] ?? null);
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }
}
