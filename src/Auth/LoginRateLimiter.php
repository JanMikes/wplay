<?php

declare(strict_types=1);

namespace App\Auth;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RateLimiter\AbstractRequestRateLimiter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

/**
 * Login throttling keyed by the RESOLVED account, so a nickname, an e-mail and the user id all
 * share one budget (per IP), plus a per-IP budget across all accounts.
 */
final class LoginRateLimiter extends AbstractRequestRateLimiter
{
    public function __construct(
        #[Autowire(service: 'limiter.login_account')] private readonly RateLimiterFactoryInterface $account,
        #[Autowire(service: 'limiter.login_ip')] private readonly RateLimiterFactoryInterface $ip,
        private readonly UserProvider $users,
    ) {
    }

    protected function getLimiters(Request $request): array
    {
        $identifier = mb_strtolower(trim((string) $request->attributes->get(SecurityRequestAttributes::LAST_USERNAME, '')));
        try {
            $identifier = $this->users->loadUserByIdentifier($identifier)->getUserIdentifier();
        } catch (AuthenticationException) {
            // unknown identifier: throttle the raw value
        }
        $ip = (string) $request->getClientIp();

        return [$this->ip->create($ip), $this->account->create($identifier.'|'.$ip)];
    }
}
