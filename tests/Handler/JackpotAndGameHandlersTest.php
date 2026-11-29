<?php

declare(strict_types=1);

namespace App\Tests\Handler;

use App\Game\CastVote;
use App\Game\DeleteProposal;
use App\Game\SaveGame;
use App\Game\SaveProposal;
use App\Game\SaveProposalHandler;
use App\Jackpot\DeleteJackpotPayout;
use App\Jackpot\JackpotBalance;
use App\Jackpot\PayOutJackpot;
use App\Jackpot\UpdateJackpotSettings;

final class JackpotAndGameHandlersTest extends HandlerTestCase
{
    public function testJackpotBalanceAndPayoutFollowTheSpecFormula(): void
    {
        // spec: balance = opening balance + Σ(tournament fee × its players) − payouts
        $this->docs()->put('settings', 'main', ['id' => 'main', 'liveId' => '', 'jackpotFee' => 50, 'jackpotStart' => 100]);
        $t = $this->tournament(['ali', 'bob', 'cid']);              // +150
        $this->docs()->put('tournaments', 'legacy', ['id' => 'legacy', 'name' => 'Imported', 'playerIds' => ['ali']]); // no fee: +0
        self::assertSame(250, self::getContainer()->get(JackpotBalance::class)->current());

        $this->as($this->admin());
        $res = $this->exec(PayOutJackpot::class, ['playerId' => 'bob', 'tournamentId' => $t]);
        self::assertSame(250, $res['amount']);
        $payout = $this->doc('jackpot', $res['id']);
        self::assertSame(['bob', $t, 250, $this->nowMs()], [$payout['pid'], $payout['tid'], $payout['amount'], $payout['ts']]);
        $this->denied(PayOutJackpot::class, ['playerId' => 'ali', 'tournamentId' => $t], 'prázdný');

        $this->exec(DeleteJackpotPayout::class, ['payoutId' => $res['id']]);
        self::assertSame(250, self::getContainer()->get(JackpotBalance::class)->current(), 'money returns to the bank');

        $this->exec(UpdateJackpotSettings::class, ['fee' => 100, 'start' => 0]);
        self::assertSame([100, 0], [$this->doc('settings', 'main')['jackpotFee'], $this->doc('settings', 'main')['jackpotStart']]);
        $this->as($this->player('pep'));
        $this->denied(UpdateJackpotSettings::class, ['fee' => 1, 'start' => 1], 'správce');
    }

    public function testAdminSavesGamesAndKeepsTheirOrder(): void
    {
        $this->as($this->admin());
        $id = $this->exec(SaveGame::class, ['name' => 'Omaha', 'bonus' => 'Full', 'rules' => '1. Krok', 'novinka' => false])['id'];
        $order = $this->doc('games', $id)['order'];
        $this->exec(SaveGame::class, ['gameId' => $id, 'name' => 'Omaha HL', 'rules' => '', 'novinka' => true]);
        self::assertSame(['Omaha HL', $order, true], [$this->doc('games', $id)['name'], $this->doc('games', $id)['order'], $this->doc('games', $id)['novinka']]);
    }

    public function testProposalsAreStampedOwnedAndCapped(): void
    {
        $ali = $this->player('ali');
        $bob = $this->player('bob');
        $this->as($ali);
        $id = $this->exec(SaveProposal::class, ['name' => 'Moje hra', 'rules' => 'R'])['id'];
        $p = $this->doc('proposals', $id);
        self::assertSame(['ali', $ali?->id, $this->nowMs()], [$p['by'], $p['uid'], $p['ts']]);

        $this->as($bob);
        $this->denied(SaveProposal::class, ['proposalId' => $id, 'name' => 'Ukradená'], 'tvůj');
        $this->denied(DeleteProposal::class, ['proposalId' => $id], 'tvůj');

        $this->as($ali);
        for ($i = 1; $i < SaveProposalHandler::MAX_OPEN; ++$i) {
            $this->exec(SaveProposal::class, ['name' => 'Hra '.$i]);
        }
        $this->denied(SaveProposal::class, ['name' => 'Šestá'], 'nejvýš');
        $this->exec(DeleteProposal::class, ['proposalId' => $id]);
        self::assertNull($this->docs()->get('proposals', $id));
    }

    public function testVotesToggleAndAMajorityPromotesTheProposal(): void
    {
        $ali = $this->player('ali');
        $bob = $this->player('bob');
        $this->player('cid');
        $this->player('pen', pending: true); // pending players do not count: N = 3, majority 2
        $this->game('klasika');
        $this->as($ali);
        $id = $this->exec(SaveProposal::class, ['name' => 'Nová', 'bonus' => 'X', 'rules' => 'R'])['id'];

        $this->denied(CastVote::class, ['gameId' => 'klasika', 'value' => 1], 'nehlasuje');
        $this->exec(CastVote::class, ['gameId' => $id, 'value' => 1]);
        $this->exec(CastVote::class, ['gameId' => $id, 'value' => 1]); // same vote again withdraws it
        self::assertEquals(new \stdClass(), $this->doc('votes', 'ali')['v']);
        $this->exec(CastVote::class, ['gameId' => $id, 'value' => 1]);
        self::assertNull($this->docs()->get('games', $id), '1 of 3 is not a majority');

        $this->as($bob);
        $this->exec(CastVote::class, ['gameId' => $id, 'value' => 1]);
        $game = $this->doc('games', $id);
        self::assertSame(['Nová', true, 'ali'], [$game['name'], $game['novinka'], $game['author']]);
        self::assertNull($this->docs()->get('proposals', $id));
    }

    /**
     * Cross-check of the formula the UI also implements (app.js jackpot()): on the production-shaped
     * fixture, balance = jackpotStart + Σ tournament.jackpotFee × its existing players − Σ payouts.
     */
    public function testJackpotBalanceOnTheProductionShapedFixture(): void
    {
        $export = \App\Doc\JsonObject::toArray(\App\Doc\Json::decode((string) file_get_contents(__DIR__.'/../fixtures/league-export.json')));
        foreach ($export as $collection => $docs) {
            foreach (\App\Doc\JsonObject::toArray($docs) as $id => $doc) {
                $doc = \App\Doc\JsonObject::toArray($doc);
                if ('tournaments' === $collection) {
                    $doc['jackpotFee'] = 50;
                }
                if ('settings' === $collection) {
                    $doc['jackpotStart'] = 300;
                }
                $this->docs()->put((string) $collection, (string) $id, $doc);
            }
        }
        $this->docs()->put('jackpot', 'j1', ['id' => 'j1', 'pid' => 'p1', 'tid' => 't1', 'amount' => 100, 'ts' => 1]);

        $expected = 300;
        foreach ($this->docs()->all('tournaments') as $t) {
            $expected += 50 * \count(array_filter($t['playerIds'], fn ($p) => null !== $this->docs()->get('players', $p)));
        }
        $expected -= 100;
        self::assertSame($expected, self::getContainer()->get(\App\Jackpot\JackpotBalance::class)->current());
        self::assertSame(350, $expected, 'fixture: 2 + 1 players × 50 Kč on top of 300, minus one 100 Kč payout');
    }

    public function testAnEvenNumberOfPlayersNeedsMoreThanHalf(): void
    {
        $voters = array_map(fn (string $id) => $this->player($id), ['ali', 'bob', 'cid', 'dan']); // N = 4 -> 3 YES
        $this->as($voters[0]);
        $id = $this->exec(SaveProposal::class, ['name' => 'Sudá', 'rules' => 'R'])['id'];
        foreach ([0, 1] as $i) {
            $this->as($voters[$i]);
            $this->exec(CastVote::class, ['gameId' => $id, 'value' => 1]);
        }
        self::assertNull($this->docs()->get('games', $id), '2 of 4 is half, not a majority');
        $this->as($voters[2]);
        $this->exec(CastVote::class, ['gameId' => $id, 'value' => 1]);
        self::assertNotNull($this->docs()->get('games', $id), '3 of 4 is ⌊4/2⌋+1');
    }

    public function testRemovingAPlayerRecountsAndCanCompleteAMajority(): void
    {
        [$ali, $bob] = [$this->player('ali'), $this->player('bob')];
        $this->player('cid');
        $this->player('dan');                    // N = 4 -> needs 3
        $this->as($ali);
        $id = $this->exec(SaveProposal::class, ['name' => 'Přepočet', 'rules' => 'R'])['id'];
        $this->exec(CastVote::class, ['gameId' => $id, 'value' => 1]);
        $this->as($bob);
        $this->exec(CastVote::class, ['gameId' => $id, 'value' => 1]);
        self::assertNull($this->docs()->get('games', $id));

        $this->as($this->admin());
        $this->exec(\App\Player\DeletePlayer::class, ['playerId' => 'dan']); // hidden -> N = 3, needs 2
        self::assertNotNull($this->docs()->get('games', $id), 'removal recounts and promotes');
    }

    public function testApprovingAPlayerRaisesTheBar(): void
    {
        [$ali, $bob, $cid] = [$this->player('ali'), $this->player('bob'), $this->player('cid')];
        $this->player('dan', pending: true);    // N = 3 while dan waits
        $this->as($ali);
        $id = $this->exec(SaveProposal::class, ['name' => 'Laťka', 'rules' => 'R'])['id'];
        $this->exec(CastVote::class, ['gameId' => $id, 'value' => 1]);

        $this->as($this->admin());
        $this->exec(\App\Player\ApprovePlayer::class, ['playerId' => 'dan']); // N = 4 -> needs 3
        $this->as($bob);
        $this->exec(CastVote::class, ['gameId' => $id, 'value' => 1]);
        self::assertNull($this->docs()->get('games', $id), '2 YES were enough before the approval, not after');
        $this->as($cid);
        $this->exec(CastVote::class, ['gameId' => $id, 'value' => 1]);
        self::assertNotNull($this->docs()->get('games', $id));
    }

    public function testPendingPlayersCannotProposeOrVote(): void
    {
        $this->as($this->player('pen', pending: true));
        $this->denied(SaveProposal::class, ['name' => 'X'], 'schválené');
        $this->game('nova', novinka: true);
        $this->denied(CastVote::class, ['gameId' => 'nova', 'value' => 1], 'schválené');
    }
}
