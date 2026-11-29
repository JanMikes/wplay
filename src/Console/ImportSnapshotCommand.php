<?php

declare(strict_types=1);

namespace App\Console;

use App\Doc\DeepMerge;
use App\Doc\DocPath;
use App\Doc\DocumentStore;
use App\Doc\Json;
use App\Doc\Schema;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Import a Hrozen liga artifact data export ({"players":{id:doc}, "tournaments":{...}, ...}).
 * Claude-runtime identity fields (uid, hasPw) are dropped — people re-link via claim links.
 * The export file holds personal data: keep it OFF the repo and the image; pipe it in on the box.
 */
#[AsCommand('app:import-snapshot', 'Import an artifact data export (JSON) into an empty league')]
final readonly class ImportSnapshotCommand
{
    private const array COLLECTIONS = ['players', 'tournaments', 'games', 'settings', 'jackpot', 'proposals'];

    public function __construct(private DocumentStore $docs)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Path to the export JSON, or "-" for stdin')] string $file,
        #[Option('Replace documents that already exist')] bool $force = false,
    ): int {
        $raw = '-' === $file ? stream_get_contents(\STDIN) : file_get_contents($file);
        $data = DeepMerge::toArray(Json::decode((string) $raw));
        $counts = $this->docs->transactional(function (DocumentStore $docs) use ($data, $force) {
            if (!$force && [] !== $docs->all('tournaments')) {
                throw new \RuntimeException('League already has tournaments; use --force to merge over them.');
            }
            $counts = [];
            foreach (self::COLLECTIONS as $c) {
                foreach (DeepMerge::toArray($data[$c] ?? []) as $id => $doc) {
                    $id = (string) $id;
                    $doc = DeepMerge::toArray($doc);
                    unset($doc['uid'], $doc['hasPw']);
                    if (!DocPath::validId($id)) {
                        throw new \RuntimeException("Invalid id {$c}/{$id}");
                    }
                    $doc['id'] = $id;
                    Schema::validate($c, $id, $doc);
                    $docs->put($c, $id, $doc);
                    $counts[$c] = ($counts[$c] ?? 0) + 1;
                }
            }

            return $counts;
        });
        $io->success('Imported: '.json_encode($counts));

        return 0;
    }
}
