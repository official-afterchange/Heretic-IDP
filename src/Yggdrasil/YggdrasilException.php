<?php

declare(strict_types=1);

namespace Heretic\Idp\Yggdrasil;

use RuntimeException;

/**
 * Error in the Yggdrasil wire format: {"error": ..., "errorMessage": ..., "cause": ...}
 */
final class YggdrasilException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $error,
        string $errorMessage,
        public readonly ?string $cause = null,
    ) {
        parent::__construct($errorMessage);
    }

    public static function invalidCredentials(): self
    {
        return new self(403, 'ForbiddenOperationException', 'Invalid credentials. Invalid username or password.');
    }

    /**
     * Mojang answered rate-limited logins with this exact 403 message.
     */
    public static function tooManyAttempts(): self
    {
        return new self(403, 'ForbiddenOperationException', 'Invalid credentials.');
    }

    public static function invalidToken(): self
    {
        return new self(403, 'ForbiddenOperationException', 'Invalid token.');
    }

    public static function forbidden(string $message): self
    {
        return new self(403, 'ForbiddenOperationException', $message);
    }

    public static function unauthorized(): self
    {
        return new self(401, 'Unauthorized', 'Missing or invalid access token.');
    }

    public static function conflict(string $message): self
    {
        return new self(409, 'Conflict', $message);
    }

    public static function illegalArgument(string $message): self
    {
        return new self(400, 'IllegalArgumentException', $message);
    }

    /**
     * @return array{error: string, errorMessage: string, cause?: string}
     */
    public function toArray(): array
    {
        $data = ['error' => $this->error, 'errorMessage' => $this->getMessage()];
        if ($this->cause !== null) {
            $data['cause'] = $this->cause;
        }

        return $data;
    }
}
