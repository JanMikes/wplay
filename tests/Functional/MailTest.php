<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Component\Mime\Email;

final class MailTest extends ApiTestCase
{
    public function testForgotPasswordMailsAWorkingResetLink(): void
    {
        $this->createPlayer('ali', 'Ali', email: 'ali@example.com');
        $this->actAs(null);

        $res = $this->api('POST', '/api/auth/forgot', ['email' => 'ALI@example.com']);
        self::assertSame(['ok' => true], $res);
        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertEmailAddressContains($mail, 'To', 'ali@example.com');
        self::assertMatchesRegularExpression('~#claim-([A-Za-z0-9_-]+)~', (string) $mail->getTextBody());
        preg_match('~#claim-([A-Za-z0-9_-]+)~', (string) $mail->getTextBody(), $m);

        $this->api('POST', '/api/auth/claim', ['token' => $m[1], 'email' => 'ali@example.com', 'password' => 'brand-new-pass']);
        $this->assertOk();
        $this->actAs(null);
        $this->api('POST', '/api/auth/login', ['login' => 'Ali', 'password' => 'brand-new-pass']);
        self::assertResponseIsSuccessful();
    }

    public function testForgotPasswordDoesNotRevealUnknownEmails(): void
    {
        $this->actAs(null);
        $res = $this->api('POST', '/api/auth/forgot', ['email' => 'nobody@example.com']);
        self::assertSame(['ok' => true], $res);
        self::assertEmailCount(0);
    }

    public function testRegistrationNotifiesAdmins(): void
    {
        $this->createAdmin();
        $this->actAs(null);
        $this->api('POST', '/api/auth/register', ['nick' => 'Nováček', 'avatar' => 3, 'email' => 'new@example.com', 'password' => 'new-pass-123']);
        $this->assertOk();
        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertEmailAddressContains($mail, 'To', 'admin@example.com');
        self::assertEmailSubjectContains($mail, 'Nováček');
    }

    public function testAdminCanSendClaimLinkByEmail(): void
    {
        $this->createPlayer('kub', 'Kubis', email: 'kub@example.com');
        $this->actAs($this->createAdmin());

        $res = $this->api('POST', '/api/admin/claim-link', ['playerId' => 'kub']);
        self::assertSame('kub@example.com', $res['email']);
        self::assertFalse($res['sent']);
        self::assertEmailCount(0);

        $res = $this->api('POST', '/api/admin/claim-link', ['playerId' => 'kub', 'send' => true]);
        self::assertTrue($res['sent']);
        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertStringContainsString((string) $res['url'], (string) $mail->getTextBody());
    }
}
