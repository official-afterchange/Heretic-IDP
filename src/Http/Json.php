<?php

declare(strict_types=1);

namespace Heretic\Idp\Http;

use Heretic\Idp\Yggdrasil\YggdrasilException;
use JsonException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class Json
{
    public static function respond(ResponseInterface $response, mixed $data, int $status = 200): ResponseInterface
    {
        $response->getBody()->write(
            json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        );

        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    public static function noContent(ResponseInterface $response): ResponseInterface
    {
        return $response->withStatus(204);
    }

    /**
     * Returns the decoded JSON body. Falls back to decoding the raw body when the
     * client did not send a JSON Content-Type (some launchers don't).
     *
     * @return array<mixed>
     */
    public static function body(ServerRequestInterface $request): array
    {
        $parsed = $request->getParsedBody();
        if (is_array($parsed)) {
            return $parsed;
        }

        try {
            $decoded = json_decode((string) $request->getBody(), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw YggdrasilException::illegalArgument('Request body must be valid JSON.');
        }

        if (!is_array($decoded)) {
            throw YggdrasilException::illegalArgument('Request body must be a JSON object or array.');
        }

        return $decoded;
    }

    /**
     * @param array<mixed> $body
     */
    public static function requireString(array $body, string $key): string
    {
        $value = $body[$key] ?? null;
        if (!is_string($value) || $value === '') {
            throw YggdrasilException::illegalArgument(sprintf('Missing or invalid field "%s".', $key));
        }

        return $value;
    }

    /**
     * @param array<mixed> $body
     */
    public static function optionalString(array $body, string $key): ?string
    {
        $value = $body[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw YggdrasilException::illegalArgument(sprintf('Field "%s" must be a string.', $key));
        }

        return $value === '' ? null : $value;
    }
}
