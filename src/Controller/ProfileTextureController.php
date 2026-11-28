<?php

declare(strict_types=1);

namespace Heretic\Idp\Controller;

use Heretic\Idp\Http\BearerToken;
use Heretic\Idp\Http\Json;
use Heretic\Idp\Repository\ProfileRepository;
use Heretic\Idp\Service\AuthService;
use Heretic\Idp\Service\TextureStorage;
use Heretic\Idp\Service\TextureType;
use Heretic\Idp\Support\Uuid;
use Heretic\Idp\Yggdrasil\YggdrasilException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use RequestParseBodyException;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\UploadedFile;

/**
 * authlib-injector texture upload API:
 *   PUT    /api/user/profile/{uuid}/{skin|cape}   multipart: file (PNG), model ("slim" or "")
 *   DELETE /api/user/profile/{uuid}/{skin|cape}
 * Requires "Authorization: Bearer <accessToken>" of the profile's owner.
 */
final readonly class ProfileTextureController
{
    public function __construct(
        private AuthService $auth,
        private ProfileRepository $profiles,
        private TextureStorage $storage,
    ) {
    }

    /**
     * @param array{uuid: string, type: string} $args
     */
    public function upload(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        [$profileId, $type] = $this->authorize($request, $args);
        [$fields, $file] = $this->multipart($request);

        if ($file === null || $file->getError() !== UPLOAD_ERR_OK) {
            throw YggdrasilException::illegalArgument('Missing or invalid "file" field.');
        }
        if ($file->getSize() !== null && $file->getSize() > TextureStorage::MAX_BYTES) {
            throw YggdrasilException::illegalArgument('Texture file is too large.');
        }

        $hash = $this->storage->store((string) $file->getStream(), $type);

        match ($type) {
            TextureType::Skin => $this->profiles->setSkin(
                $profileId,
                $hash,
                ($fields['model'] ?? '') === 'slim' ? 'slim' : 'default',
            ),
            TextureType::Cape => $this->profiles->setCape($profileId, $hash),
        };

        return Json::noContent($response);
    }

    /**
     * @param array{uuid: string, type: string} $args
     */
    public function delete(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        [$profileId, $type] = $this->authorize($request, $args);

        match ($type) {
            TextureType::Skin => $this->profiles->setSkin($profileId, null),
            TextureType::Cape => $this->profiles->setCape($profileId, null),
        };

        return Json::noContent($response);
    }

    /**
     * @param array{uuid: string, type: string} $args
     * @return array{string, TextureType}
     */
    private function authorize(ServerRequestInterface $request, array $args): array
    {
        $type = TextureType::tryFrom($args['type']);
        $profileId = Uuid::normalize($args['uuid']);
        if ($type === null || $profileId === null) {
            throw new HttpNotFoundException($request);
        }

        $accessToken = BearerToken::from($request);
        $token = $accessToken === null ? null : $this->auth->findValidToken($accessToken);
        if ($token === null) {
            throw new YggdrasilException(401, 'Unauthorized', 'Missing or invalid access token.');
        }

        $profile = $this->profiles->findById($profileId);
        if ($profile === null) {
            throw new HttpNotFoundException($request);
        }
        if ($profile['user_id'] !== $token['user_id']) {
            throw YggdrasilException::forbidden('You do not own this profile.');
        }

        return [$profileId, $type];
    }

    /**
     * PHP only fills $_FILES for POST; for PUT we parse the multipart body ourselves (PHP 8.4+).
     *
     * @return array{array<string, mixed>, ?UploadedFileInterface}
     */
    private function multipart(ServerRequestInterface $request): array
    {
        $files = $request->getUploadedFiles();
        $fields = $request->getParsedBody();
        if (isset($files['file'])) {
            return [is_array($fields) ? $fields : [], $files['file'] instanceof UploadedFileInterface ? $files['file'] : null];
        }

        try {
            [$fields, $rawFiles] = request_parse_body();
        } catch (RequestParseBodyException) {
            throw YggdrasilException::illegalArgument('Body must be multipart/form-data.');
        }

        $raw = $rawFiles['file'] ?? null;
        if (!is_array($raw) || !is_string($raw['tmp_name'] ?? null)) {
            return [$fields, null];
        }

        return [$fields, new UploadedFile(
            $raw['tmp_name'],
            $raw['name'] ?? null,
            $raw['type'] ?? null,
            $raw['size'] ?? null,
            $raw['error'] ?? UPLOAD_ERR_OK,
        )];
    }
}
