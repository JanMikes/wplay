<?php

declare(strict_types=1);

namespace App\Tests\Handler;

use App\Bus\Command;
use App\Bus\CommandRegistry;
use App\Bus\TransactionMiddleware;
use App\Doc\AccessDenied;
use App\Doc\JsonObject;
use App\Doc\Json;
use App\Doc\Schema;
use App\Player\CreatePlayer;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Middleware\StackMiddleware;

final class BusAndDomainTest extends HandlerTestCase
{
    public function testAFailingCommandLeavesNothingBehind(): void
    {
        $docs = $this->docs();
        $failing = new class($docs) implements MiddlewareInterface {
            public function __construct(private readonly \App\Doc\DocumentStore $docs)
            {
            }

            public function handle(Envelope $envelope, StackInterface $stack): Envelope
            {
                $this->docs->put('games', 'half', ['id' => 'half', 'name' => 'Half-written']);
                throw new AccessDenied('boom');
            }
        };
        $tx = self::getContainer()->get(TransactionMiddleware::class);
        try {
            $tx->handle(new Envelope(new \stdClass()), new StackMiddleware([$tx, $failing]));
            self::fail('expected the failure to propagate');
        } catch (AccessDenied) {
        }
        self::assertNull($docs->get('games', 'half'), 'the transaction was rolled back');
    }

    public function testHandlerExceptionsReachTheCallerUnwrapped(): void
    {
        $this->expectException(AccessDenied::class);
        $this->as(null);
        $this->exec(CreatePlayer::class, ['nick' => 'X', 'avatar' => 1]);
    }

    public function testInvalidDocumentsCannotBeStoredEvenByHandlers(): void
    {
        $this->expectException(AccessDenied::class);
        $this->docs()->put('players', 'x', ['id' => 'x', 'nick' => 'X', 'isAdmin' => true]);
    }

    public function testEveryCommandIsDocumentedInTheDomainReference(): void
    {
        $domain = (string) file_get_contents(\dirname(__DIR__, 2).'/docs/DOMAIN.md');
        $commands = [];
        foreach ((new Finder())->files()->in(\dirname(__DIR__, 2).'/src')->name('*.php') as $file) {
            $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (class_exists($class) && is_subclass_of($class, Command::class)) {
                $commands[] = (new \ReflectionClass($class))->getShortName();
            }
        }
        self::assertGreaterThanOrEqual(\count(CommandRegistry::COMMANDS) + 3, \count($commands));
        foreach ($commands as $name) {
            self::assertStringContainsString("`{$name}`", $domain, "{$name} is missing from docs/DOMAIN.md");
        }
        foreach (array_keys(CommandRegistry::COMMANDS) as $name) {
            self::assertContains($name, $commands);
        }
    }

    public function testTheLeagueExportShapeFitsTheSchema(): void
    {
        // sanitised fixture with the exact shape of the production import (no real data)
        $export = JsonObject::toArray(Json::decode((string) file_get_contents(__DIR__.'/../fixtures/league-export.json')));
        $count = 0;
        foreach ($export as $collection => $docs) {
            foreach (JsonObject::toArray($docs) as $id => $doc) {
                Schema::validate((string) $collection, (string) $id, JsonObject::toArray($doc));
                ++$count;
            }
        }
        self::assertSame(6, $count);
    }
}
