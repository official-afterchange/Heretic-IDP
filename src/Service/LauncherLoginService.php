<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

use Heretic\Idp\Repository\LauncherCodeRepository;
use Heretic\Idp\Support\Pkce;
use Heretic\Idp\Yggdrasil\YggdrasilException;

/**
 * Website login for the launcher, so the password is only ever typed on the website:
 *  1. the launcher opens /account#/launcher?state=…&challenge=… (challenge = PKCE S256 of a secret verifier);
 *  2. the logged-in player approves: authorize() gives the page a single-use code, which it hands to the
 *     launcher through a heretic://auth?code=…&state=… link (the launcher checks state against its own);
 *  3. the launcher trades the code and its verifier for a Yggdrasil session: exchange().
 */
final readonly class LauncherLoginService
{
    /** Time to get from the website to the launcher. */
    public const int CODE_TTL_SECONDS = 120;

    public function __construct(
        private LauncherCodeRepository $codes,
        private AuthService $auth,
    ) {
    }

    /**
     * @return string the code for the heretic:// link
     */
    public function authorize(string $userId, string $codeChallenge): string
    {
        if (!Pkce::isValidChallenge($codeChallenge)) {
            throw YggdrasilException::illegalArgument('Invalid codeChallenge.');
        }

        return $this->codes->issue($userId, $codeChallenge, self::CODE_TTL_SECONDS);
    }

    /**
     * @return array<string, mixed> the same body as POST /authserver/authenticate
     */
    public function exchange(string $code, string $codeVerifier, ?string $clientToken): array
    {
        if ($clientToken !== null && ($clientToken === '' || strlen($clientToken) > 255)) {
            throw YggdrasilException::illegalArgument('Invalid clientToken.');
        }

        $grant = $this->codes->consume($code);
        if ($grant === null || !Pkce::matches($codeVerifier, $grant['code_challenge'])) {
            throw YggdrasilException::forbidden('Invalid or expired launcher code.');
        }

        return $this->auth->authenticateUser($grant['user_id'], $clientToken);
    }
}
