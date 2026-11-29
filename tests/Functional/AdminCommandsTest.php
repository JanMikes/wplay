<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Auth\UserRepository;
use App\Doc\DocumentStore;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdminCommandsTest extends KernelTestCase
{
    private function tester(string $command): CommandTester
    {
        return new CommandTester((new Application(self::bootKernel()))->find($command));
    }

    public function testCreateAdminPromoteAndRevoke(): void
    {
        $tester = $this->tester('app:user:create-admin');
        $users = self::getContainer()->get(UserRepository::class);

        $tester->setInputs(['short', 'long-enough-pass']);
        $tester->execute(['email' => 'boss@example.com', '--player' => 'p1']);
        $tester->assertCommandIsSuccessful();

        $user = $users->findByEmail('boss@example.com');
        self::assertNotNull($user);
        self::assertTrue($user->isAdmin());
        self::assertSame('p1', $user->playerId);
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'long-enough-pass'));

        $tester->execute(['email' => 'boss@example.com', '--revoke' => true]);
        $tester->assertCommandIsSuccessful();
        self::assertFalse($users->findByEmail('boss@example.com')?->isAdmin());

        $tester->execute(['email' => 'nobody@example.com', '--revoke' => true]);
        self::assertSame(1, $tester->getStatusCode());
    }

    public function testImportSnapshotDropsIdentityFieldsAndStampsIds(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'wplay-export');
        self::assertIsString($file);
        file_put_contents($file, <<<'JSON'
            {
              "players": {"p1": {"nick": "Honza", "avatar": 2, "uid": "claude-user-1", "hasPw": true}},
              "tournaments": {"t1": {"name": "Hrozen #1", "status": "done", "scores": {}, "playerIds": ["p1"]}},
              "settings": {"main": {"liveId": "", "jackpotFee": 50}},
              "emails": {"p1": "honza@example.com"}
            }
            JSON);

        try {
            $tester = $this->tester('app:import-snapshot');
            $docs = self::getContainer()->get(DocumentStore::class);

            $tester->execute(['file' => $file]);
            $tester->assertCommandIsSuccessful();
            self::assertEquals(['id' => 'p1', 'nick' => 'Honza', 'avatar' => 2], $docs->get('players', 'p1'));
            self::assertSame('t1', $docs->get('tournaments', 't1')['id'] ?? null);
            self::assertInstanceOf(\stdClass::class, $docs->get('tournaments', 't1')['scores'] ?? null);
            self::assertSame([], $docs->all('emails'), 'e-mails are never imported into the public store');

            // The league now has tournaments: a second import needs --force.
            $this->expectExceptionObject(new \RuntimeException('League already has tournaments; use --force to merge over them.'));
            $tester->execute(['file' => $file]);
        } finally {
            unlink($file);
        }
    }
}
