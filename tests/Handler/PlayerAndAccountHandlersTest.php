<?php

declare(strict_types=1);

namespace App\Tests\Handler;

use App\Account\ChangePassword;
use App\Account\ClaimProfile;
use App\Account\IssueClaimLink;
use App\Account\RegisterPlayer;
use App\Account\RequestPasswordReset;
use App\Auth\ClaimTokens;
use App\Mail\LeagueMailer;
use App\Player\ApprovePlayer;
use App\Player\CreatePlayer;
use App\Player\DeletePlayer;
use App\Player\RejectRegistration;
use App\Player\UpdatePlayerProfile;
use App\Tournament\RecordGameResult;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class PlayerAndAccountHandlersTest extends HandlerTestCase
{
    public function testDeletingAPlayerHidesItKeepsHistoryAndDisablesTheLogin(): void
    {
        $t = $this->tournament(['ali', 'bob']);
        $ali = $this->user('ali@example.com', [], 'ali');
        $this->docs()->put('players', 'ali', ['uid' => $ali->id] + $this->doc('players', 'ali'));
        $this->as($this->admin());
        $this->exec(RecordGameResult::class, ['tournamentId' => $t, 'playerId' => 'ali', 'gameId' => 'klasika', 'points' => 1]);

        $this->exec(DeletePlayer::class, ['playerId' => 'ali']);

        $player = $this->doc('players', 'ali');
        self::assertTrue($player['hidden'], 'spec: "Smazaný hráč se jen skryje"');
        self::assertArrayNotHasKey('uid', $player);
        self::assertSame(1, $this->doc('tournaments', $t)['scores']['ali']['klasika'], 'results stay in history');
        self::assertNull($this->users()->findByEmail('ali@example.com'), 'the account can no longer sign in');
    }

    public function testDeletingTheAdminsOwnPlayerKeepsTheAdminLogin(): void
    {
        $admin = $this->admin();
        $this->player('jan', account: false);
        $admin->playerId = 'jan';
        $this->users()->save($admin);
        $this->as($admin);
        $this->exec(DeletePlayer::class, ['playerId' => 'jan']);
        self::assertNull($this->users()->findByEmail('admin@example.com')?->playerId);
        self::assertTrue($this->users()->findByEmail('admin@example.com')?->isAdmin());
    }

    public function testRejectingARegistrationDeletesItButOnlyWhilePending(): void
    {
        $this->player('pen', pending: true);
        $this->player('ali');
        $this->as($this->admin());
        $this->denied(RejectRegistration::class, ['playerId' => 'ali'], 'nečeká');
        $this->exec(RejectRegistration::class, ['playerId' => 'pen']);
        self::assertNull($this->docs()->get('players', 'pen'));
        self::assertNull($this->users()->findByEmail('pen@example.com'));
    }

    public function testApproveAndProfileRules(): void
    {
        $pen = $this->player('pen', pending: true);
        $ali = $this->player('ali', 'Ali');

        $this->as($pen);
        $this->denied(UpdatePlayerProfile::class, ['playerId' => 'pen', 'nick' => 'Novy', 'avatar' => 2], 'schválené');

        $this->as($this->admin());
        $this->exec(ApprovePlayer::class, ['playerId' => 'pen']);
        self::assertSame(false, $this->doc('players', 'pen')['hidden']);
        self::assertArrayNotHasKey('pending', $this->doc('players', 'pen'));
        $id = $this->exec(CreatePlayer::class, ['nick' => 'Kubis', 'avatar' => 12])['id'];
        self::assertSame('Kubis', $this->doc('players', $id)['nick']);

        $this->as($pen);
        $this->exec(UpdatePlayerProfile::class, ['playerId' => 'pen', 'nick' => 'Pena', 'avatar' => 3]);
        self::assertSame(['Pena', 3], [$this->doc('players', 'pen')['nick'], $this->doc('players', 'pen')['avatar']]);
        $this->denied(UpdatePlayerProfile::class, ['playerId' => 'ali', 'nick' => 'X', 'avatar' => 1], 'svůj');
        $this->denied(UpdatePlayerProfile::class, ['playerId' => 'pen', 'nick' => 'ALI', 'avatar' => 1], 'existuje');
        $this->denied(UpdatePlayerProfile::class, ['playerId' => 'pen', 'nick' => 'a@b', 'avatar' => 1], 'bez @');
        self::assertNotNull($ali);
    }

    public function testRegistrationCreatesAPendingPlayerAndNotifiesAdminsAfterCommit(): void
    {
        $this->admin();
        $user = $this->exec(RegisterPlayer::class, ['nick' => 'Nováček', 'avatar' => 4, 'email' => 'new@example.com', 'password' => 'new-pass-123']);
        $player = $this->doc('players', (string) $user->playerId);
        self::assertSame([true, true, $user->id], [$player['pending'], $player['hidden'], $player['uid']]);

        self::getContainer()->get(LeagueMailer::class)->flush(); // over HTTP this runs after the response
        self::assertEmailCount(1);
        self::assertEmailSubjectContains(self::getMailerMessage() ?? self::fail(), 'Nováček');

        $this->denied(RegisterPlayer::class, ['nick' => 'Jiný', 'avatar' => 1, 'email' => 'NEW@example.com', 'password' => 'x-pass-1234'], 'e-mail');
        $this->denied(RegisterPlayer::class, ['nick' => 'Krátké', 'avatar' => 1, 'email' => 'k@example.com', 'password' => 'short'], '8 znaků');
    }

    public function testPasswordResetWorksForAnAccountWithoutAPlayer(): void
    {
        $this->admin(); // admin@example.com has no player
        $this->exec(RequestPasswordReset::class, ['email' => 'admin@example.com']);
        self::getContainer()->get(LeagueMailer::class)->flush();
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame(1, preg_match('~#claim-([A-Za-z0-9_-]+)~', (string) $mail->getTextBody(), $m));

        $user = $this->exec(ClaimProfile::class, ['token' => $m[1], 'email' => 'admin@example.com', 'password' => 'brand-new-pass']);
        self::assertTrue($user->isAdmin());
        self::assertNull($user->playerId, 'no player is created for a reset');
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($this->users()->find($user->id) ?? self::fail(), 'brand-new-pass'));
        $this->denied(ClaimProfile::class, ['token' => $m[1], 'email' => 'admin@example.com', 'password' => 'again-pass-1'], 'neplatný');

        $this->exec(RequestPasswordReset::class, ['email' => 'nobody@example.com']);
        self::getContainer()->get(LeagueMailer::class)->flush();
        self::assertEmailCount(1, message: 'unknown e-mails get no mail (and the same answer)');
    }

    public function testClaimLinkCreatesAnAccountForAPlayerAndCanBeMailed(): void
    {
        $this->player('kub', 'Kubis', account: false);
        $this->as($this->admin());
        $res = $this->exec(IssueClaimLink::class, ['playerId' => 'kub', 'send' => true]);
        self::assertNull($res['email']);
        self::assertFalse($res['queued'], 'no e-mail known yet');
        $token = substr($res['url'], (int) strpos($res['url'], '#claim-') + 7);
        self::assertSame(['playerId' => 'kub', 'userId' => null], self::getContainer()->get(ClaimTokens::class)->peek($token));

        $this->as(null);
        $user = $this->exec(ClaimProfile::class, ['token' => $token, 'email' => 'kub@example.com', 'password' => 'kub-pass-123']);
        self::assertSame('kub', $user->playerId);
        self::assertSame($user->id, $this->doc('players', 'kub')['uid']);

        $this->as($this->admin());
        $res = $this->exec(IssueClaimLink::class, ['playerId' => 'kub', 'send' => true]);
        self::assertTrue($res['queued']);
        self::getContainer()->get(LeagueMailer::class)->flush();
        self::assertEmailAddressContains(self::getMailerMessage() ?? self::fail(), 'To', 'kub@example.com');
    }

    public function testChangePasswordChecksTheCurrentOneAndTheLength(): void
    {
        $ali = $this->player('ali');
        self::assertNotNull($ali);
        $this->as(null);
        $this->denied(ChangePassword::class, ['currentPassword' => 'secret-pass-1', 'newPassword' => 'brand-new-pass'], 'přihlášený');

        $this->as($ali);
        $this->denied(ChangePassword::class, ['currentPassword' => 'wrong-pass-1', 'newPassword' => 'brand-new-pass'], 'nesouhlasí');
        $this->denied(ChangePassword::class, ['currentPassword' => 'secret-pass-1', 'newPassword' => 'short'], '8 znaků');

        $this->exec(ChangePassword::class, ['currentPassword' => 'secret-pass-1', 'newPassword' => 'brand-new-pass']);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $stored = $this->users()->find($ali->id) ?? self::fail();
        self::assertTrue($hasher->isPasswordValid($stored, 'brand-new-pass'));
        self::assertFalse($hasher->isPasswordValid($stored, 'secret-pass-1'), 'the old password no longer works');
    }

    public function testUsingOneLinkRevokesEveryOtherUnusedLinkOfThatAccount(): void
    {
        $ali = $this->player('ali');
        self::assertNotNull($ali);
        $tokens = self::getContainer()->get(ClaimTokens::class);
        $first = $tokens->issueForUser($ali->id);      // two "Zapomenuté heslo" mails
        $second = $tokens->issueForUser($ali->id);
        $adminLink = $tokens->issueForPlayer('ali', null);

        $this->as(null);
        $this->exec(ClaimProfile::class, ['token' => $first, 'email' => 'ali@example.com', 'password' => 'brand-new-pass']);
        self::assertNull($tokens->peek($second), 'the second reset mail no longer works');
        self::assertNull($tokens->peek($adminLink), 'nor an older admin claim link');
        $this->denied(ClaimProfile::class, ['token' => $second, 'email' => 'ali@example.com', 'password' => 'takeover-pass'], 'neplatný');
    }

    public function testChangePasswordRevokesPendingLinks(): void
    {
        $ali = $this->player('ali');
        self::assertNotNull($ali);
        $tokens = self::getContainer()->get(ClaimTokens::class);
        $reset = $tokens->issueForUser($ali->id);
        $claim = $tokens->issueForPlayer('ali', null);

        $this->as($ali);
        $this->exec(ChangePassword::class, ['currentPassword' => 'secret-pass-1', 'newPassword' => 'brand-new-pass']);
        self::assertNull($tokens->peek($reset));
        self::assertNull($tokens->peek($claim));
    }
}
