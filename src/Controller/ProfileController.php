<?php

declare(strict_types=1);

namespace Heretic\Idp\Controller;

use Heretic\Idp\Http\Json;
use Heretic\Idp\Repository\ProfileRepository;
use Heretic\Idp\Service\ProfileSerializer;
use Heretic\Idp\Support\PlayerName;
use Heretic\Idp\Yggdrasil\YggdrasilException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;

final readonly class ProfileController
{
    private const int MAX_NAMES = 10;

    public function __construct(
        private ProfileRepository $profiles,
        private ProfileSerializer $serializer,
    ) {
    }

    /**
     * POST /api/profiles/minecraft with body ["name1", "name2", ...]
     */
    public function lookupByNames(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = Json::body($request);
        if (!array_is_list($body)) {
            throw YggdrasilException::illegalArgument('Body must be a JSON array of names.');
        }
        if (count($body) > self::MAX_NAMES) {
            throw YggdrasilException::illegalArgument(sprintf('Not more than %d profile names allowed.', self::MAX_NAMES));
        }

        $names = array_values(array_unique(array_filter(
            $body,
            static fn (mixed $n): bool => is_string($n) && PlayerName::isValid($n),
        )));

        return Json::respond(
            $response,
            array_map($this->serializer->brief(...), $this->profiles->findByNames($names)),
        );
    }

    /**
     * GET /api/users/profiles/minecraft/{name} (Mojang API, used by /whitelist add, /op...)
     * and GET /minecraftservices/minecraft/profile/lookup/name/{name}.
     * Names are matched case-insensitively; 404 when nobody has it.
     *
     * @param array{name: string} $args
     */
    public function lookupByName(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $profile = PlayerName::isValid($args['name']) ? $this->profiles->findByName($args['name']) : null;
        if ($profile === null) {
            throw new HttpNotFoundException($request, sprintf("Couldn't find any profile with name %s", $args['name']));
        }

        return Json::respond($response, $this->serializer->brief($profile));
    }
}
