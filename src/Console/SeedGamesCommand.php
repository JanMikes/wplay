<?php

declare(strict_types=1);

namespace App\Console;

use App\Doc\DocumentStore;
use App\Doc\Json;
use App\Doc\Schema;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Idempotent: inserts the default game catalogue + settings only when the store has no games yet. */
#[AsCommand('app:seed-games', 'Seed the default game catalogue and settings into an empty database')]
final readonly class SeedGamesCommand
{
    public function __construct(
        private DocumentStore $docs,
        #[Autowire('%kernel.project_dir%/resources/games.json')] private string $file,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $this->docs->transactional(function (DocumentStore $docs) use ($io) {
            if ([] !== $docs->all('games')) {
                $io->writeln('games already present - nothing to seed');

                return;
            }
            $games = (array) Json::decode((string) file_get_contents($this->file));
            foreach ($games as $id => $game) {
                $game = (array) $game;
                unset($game['author']);
                Schema::validate('games', (string) $id, $game);
                $docs->put('games', (string) $id, $game);
            }
            if (null === $docs->get('settings', 'main')) {
                $docs->put('settings', 'main', ['id' => 'main', 'liveId' => '', 'paySplit2' => [43.3, 21.7, 35], 'jackpotFee' => 50]);
            }
            $io->success(\sprintf('Seeded %d games.', \count($games)));
        });

        return 0;
    }
}
