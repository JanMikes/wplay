<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Auth\LoginRateLimiter;
use App\Doc\AccessPolicy;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mime\Email;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

/** One test per finding of the 2026-11-29 security review. */
final class SecurityRegressionTest extends ApiTestCase
{
    public function testPercentEncodedApiPathStillNeedsTheCsrfHeader(): void
    {
        $this->actAs(null);
        $this->client->request('POST', '/%61pi/auth/register', server: ['CONTENT_TYPE' => 'text/plain'],
            content: '{"nick":"Csrf","avatar":1,"email":"csrf@example.com","password":"csrf-pass-1"}');
        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->users()->findByEmail('csrf@example.com'));
    }

    public function testAnyMutatingPathNeedsTheCsrfHeader(): void
    {
        $this->client->request('POST', '/anything', server: ['CONTENT_TYPE' => 'text/plain'], content: 'x');
        self::assertResponseStatusCodeSame(403);
    }

    public function testOversizedBodyIsRefusedBeforeDecoding(): void
    {
        $this->actAs(null);
        $this->client->request('POST', '/api/doc', server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'wplay', 'CONTENT_LENGTH' => '50000000',
        ], content: '{}');
        self::assertResponseStatusCodeSame(413);
    }

    public function testChunkedBodyWithoutLengthIsRefused(): void
    {
        $this->client->request('POST', '/api/doc', server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'wplay', 'HTTP_TRANSFER_ENCODING' => 'chunked',
        ], content: '{}');
        self::assertResponseStatusCodeSame(413);
    }

    public function testResetLinkIgnoresForwardedHostAndHostHeaders(): void
    {
        $this->createPlayer('ali', 'Ali', email: 'ali@example.com');
        $this->actAs(null);
        $this->client->request('POST', '/api/auth/forgot', server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'wplay',
            'HTTP_X_FORWARDED_HOST' => 'evil.example', 'REMOTE_ADDR' => '10.0.0.5',
        ], content: '{"email":"ali@example.com"}');
        self::assertResponseIsSuccessful();
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertStringContainsString('https://wplay.test/#claim-', (string) $mail->getTextBody());
        self::assertStringNotContainsString('evil', (string) $mail->getTextBody());
    }

    public function testUntrustedHostHeaderIsRejected(): void
    {
        $this->client->request('GET', '/api/state', server: ['HTTP_HOST' => 'evil.example']);
        self::assertResponseStatusCodeSame(400);
    }

    public function testResetRequestDoesNotCancelAnAdminClaimLink(): void
    {
        $this->createPlayer('ali', 'Ali', email: 'ali@example.com');
        $this->actAs($this->createAdmin());
        $link = $this->api('POST', '/api/admin/claim-link', ['playerId' => 'ali']);
        $token = substr((string) $link['url'], strpos((string) $link['url'], '#claim-') + 7);

        $this->actAs(null);
        $this->api('POST', '/api/auth/forgot', ['email' => 'ali@example.com']);
        $this->client->request('GET', '/api/auth/claim/'.$token);
        self::assertResponseIsSuccessful();
    }

    public function testPendingPlayerCannotEditOwnProfile(): void
    {
        $user = $this->createPlayer('pen', 'Pending', pending: true);
        $this->actAs($user);
        $this->write('merge', 'players/pen', ['nick' => 'Renamed']);
        $this->assertDenied();
    }

    public function testOpenProposalsArePerPlayerCapped(): void
    {
        $this->actAs($this->createPlayer('ali', 'Ali'));
        for ($i = 0; $i < AccessPolicy::MAX_OPEN_PROPOSALS; ++$i) {
            $this->write('set', 'proposals/n'.$i, ['name' => 'Hra '.$i]);
            $this->assertOk();
        }
        $this->write('set', 'proposals/nx', ['name' => 'One too many']);
        $this->assertDenied();
        $this->write('merge', 'proposals/n0', ['name' => 'Editing an existing one is fine']);
        $this->assertOk();
    }

    public function testRegistrationErrorDoesNotSayTheEmailBelongsToAPlayer(): void
    {
        $this->createPlayer('ali', 'Ali', email: 'ali@example.com');
        $this->actAs(null);
        $res = $this->api('POST', '/api/auth/register', ['nick' => 'Other', 'avatar' => 1, 'email' => 'ali@example.com', 'password' => 'other-pass-1']);
        $this->assertDenied();
        self::assertStringNotContainsString('jiný hráč', (string) $res['message']);
    }

    public function testLoginThrottleSharesOneBudgetAcrossNickEmailAndId(): void
    {
        $user = $this->createPlayer('ali', 'Ali', email: 'ali@example.com');
        self::assertNotNull($user);
        $limiter = self::getContainer()->get(LoginRateLimiter::class);
        $keys = [];
        foreach (['Ali', 'ALI@example.com', $user->id] as $alias) {
            $req = new Request(server: ['REMOTE_ADDR' => '203.0.113.9']);
            $req->attributes->set(SecurityRequestAttributes::LAST_USERNAME, $alias);
            for ($i = 0; $i < 2; ++$i) {
                $limit = $limiter->consume($req);
            }
            $keys[] = $limit->getRemainingTokens();
        }
        // 5 per account: 2 + 2 + 2 consumed from ONE bucket -> the third alias is already refused.
        self::assertSame([3, 1, 0], $keys);
    }

    public function testNonJsonLoginIsAClientErrorNotAServerError(): void
    {
        $this->client->request('POST', '/api/auth/login', server: ['CONTENT_TYPE' => 'text/plain', 'HTTP_X_REQUESTED_WITH' => 'wplay'], content: 'login=a&password=b');
        self::assertResponseStatusCodeSame(400);
    }
}
