<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Doc\DocumentStore;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class SeedGamesCommandTest extends KernelTestCase
{
    public function testSeedsGamesAndSettingsOnce(): void
    {
        $kernel = self::bootKernel();
        $tester = new CommandTester((new Application($kernel))->find('app:seed-games'));
        $docs = self::getContainer()->get(DocumentStore::class);

        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        $games = $docs->all('games');
        self::assertNotEmpty($games);
        self::assertArrayHasKey('klasika', $games);
        self::assertSame('main', $docs->get('settings', 'main')['id'] ?? null);

        $rev = $docs->currentRev();
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('nothing to seed', $tester->getDisplay());
        self::assertSame($rev, $docs->currentRev());
    }
}
