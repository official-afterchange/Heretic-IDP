<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

use Heretic\Idp\Config;
use Symfony\Component\Mailer\Mailer as SymfonyMailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Sends plain-text mails. Failures are logged, never thrown: a broken SMTP server must not
 * break registration, and the user can ask for the mail again.
 */
final class Mailer
{
    private ?SymfonyMailer $mailer = null;

    public function __construct(private readonly Config $config)
    {
    }

    public function send(string $to, string $subject, string $text): bool
    {
        try {
            $this->mailer ??= new SymfonyMailer(Transport::fromDsn($this->config->mailerDsn));
            $this->mailer->send(
                (new Email())
                    ->from(Address::create($this->config->mailFrom))
                    ->to($to)
                    ->subject($subject)
                    ->text($text),
            );

            return true;
        } catch (Throwable $e) {
            error_log(sprintf('Mail "%s" could not be sent: %s', $subject, $e->getMessage()));

            return false;
        }
    }
}
