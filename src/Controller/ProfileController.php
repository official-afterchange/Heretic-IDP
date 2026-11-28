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
}
