<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

use Heretic\Idp\Config;
use Heretic\Idp\Repository\EmailTokenRepository;
use Heretic\Idp\Repository\TokenRepository;
use Heretic\Idp\Repository\UserRepository;
use Heretic\Idp\Yggdrasil\YggdrasilException;

/**
 * Email verification and password reset by email.
 */
final readonly class AccountEmailService
{
    public const int VERIFY_TTL_SECONDS = 86400;
    public const int RESET_TTL_SECONDS = 3600;

    public function __construct(
        private Config $config,
        private UserRepository $users,
        private EmailTokenRepository $emailTokens,
        private TokenRepository $tokens,
        private Mailer $mailer,
        private RateLimiter $rateLimiter,
        private LoginRateLimiter $loginRateLimiter,
    ) {
    }

    /**
     * Sends (or re-sends) the verification link. Previous links stop working.
     */
    public function sendVerification(string $userId): void
    {
        $user = $this->users->findById($userId);
        if ($user === null) {
            throw YggdrasilException::unauthorized();
        }
        if ($user['email_verified_at'] !== null) {
            throw YggdrasilException::illegalArgument('Email address already verified.');
        }

        $this->rateLimiter->hit('verify-mail', $userId, 3, 3600);
        $this->emailTokens->deleteForUser($userId, 'verify');
        $token = $this->emailTokens->issue($userId, 'verify', self::VERIFY_TTL_SECONDS);

        $this->sendAccountMail(
            $user['email'],
            'Vérifiez votre adresse email',
            [
                'Bienvenue sur ' . $this->config->siteName . ' !',
                'Confirmez votre adresse email en ouvrant ce lien (valable 24 heures).',
            ],
            'Vérifier mon adresse',
            $this->config->appUrl . '/account/verify-email?token=' . $token,
            'Si vous n’avez pas créé de compte, ignorez ce message.',
        );
    }

    public function verify(string $token): bool
    {
        $userId = $this->emailTokens->consume($token, 'verify');
        if ($userId === null) {
            return false;
        }
        $this->users->markEmailVerified($userId);

        return true;
    }

    /**
     * Always silent about whether the email exists, to prevent account enumeration.
     */
    public function requestPasswordReset(string $email, ?string $ip): void
    {
        if ($ip !== null) {
            $this->rateLimiter->hit('reset-ip', $ip, 5, 3600);
        }
        $this->rateLimiter->hit('reset-email', $email, 3, 3600);

        $user = $this->users->findByEmail(trim($email));
        if ($user === null) {
            return;
        }

        $this->emailTokens->deleteForUser($user['id'], 'reset');
        $token = $this->emailTokens->issue($user['id'], 'reset', self::RESET_TTL_SECONDS);

        $this->sendAccountMail(
            $user['email'],
            'Réinitialisez votre mot de passe',
            [
                'Une réinitialisation du mot de passe de votre compte ' . $this->config->siteName . ' a été demandée.',
                'Choisissez un nouveau mot de passe avec ce lien (valable 1 heure).',
            ],
            'Choisir un nouveau mot de passe',
            $this->config->appUrl . '/account/reset-password?token=' . $token,
            'Si ce n’est pas vous, ignorez ce message : votre mot de passe reste inchangé.',
        );
    }

    /**
     * A mail with one link, as plain text and as HTML in the website's look (MailTemplate).
     *
     * @param list<string> $paragraphs
     */
    private function sendAccountMail(
        string $to,
        string $subject,
        array $paragraphs,
        string $actionLabel,
        string $actionUrl,
        string $note,
    ): void {
        $text = implode("\n\n", [...$paragraphs, $actionUrl, $note]);
        $html = MailTemplate::render(
            $this->config->siteName,
            $this->config->appUrl,
            $subject,
            $paragraphs,
            $actionLabel,
            $actionUrl,
            $note,
        );
        $this->mailer->send($to, $subject, $text, $html);
    }

    public function resetPassword(string $token, string $newPassword): void
    {
        // Check the policy first so a too-short password doesn't burn the token.
        AccountService::assertPasswordPolicy($newPassword);

        $userId = $this->emailTokens->consume($token, 'reset');
        $user = $userId === null ? null : $this->users->findById($userId);
        if ($user === null) {
            throw YggdrasilException::forbidden('Invalid or expired reset link.');
        }

        $this->users->updatePasswordHash($user['id'], password_hash($newPassword, PASSWORD_DEFAULT));
        $this->tokens->deleteByUser($user['id']);
        $this->loginRateLimiter->clearLogin($user['email']);
        // Receiving the mail proves ownership of the address.
        if ($user['email_verified_at'] === null) {
            $this->users->markEmailVerified($user['id']);
        }
    }
}
