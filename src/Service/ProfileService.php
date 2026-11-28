<?php

declare(strict_types=1);

namespace Heretic\Idp\Service;

use Heretic\Idp\Config;
use Heretic\Idp\Repository\ProfileNameHistoryRepository;
use Heretic\Idp\Repository\ProfileRepository;
use Heretic\Idp\Support\PlayerName;
use Heretic\Idp\Yggdrasil\YggdrasilException;
use PDO;
use PDOException;
use Throwable;

final readonly class ProfileService
{
    private const int DAY = 86400;

    public function __construct(
        private Config $config,
        private PDO $db,
        private ProfileRepository $profiles,
        private ProfileNameHistoryRepository $history,
    ) {
    }

    /**
     * Fails unless $name is well-formed, unused, and not recently given up by another profile.
     */
    public function assertNameAvailable(string $name, ?string $forProfileId = null): void
    {
        if (!PlayerName::isValid($name)) {
            throw YggdrasilException::illegalArgument('Player name must be 3-16 characters: letters, digits, underscore.');
        }

        $existing = $this->profiles->findByName($name);
        if ($existing !== null && $existing['id'] !== $forProfileId) {
            throw YggdrasilException::conflict('Player name already taken.');
        }

        $since = time() - $this->config->nameReservationDays * self::DAY;
        if ($this->history->isReservedForOther($name, $since, $forProfileId)) {
            throw YggdrasilException::conflict('Player name was recently used by another player.');
        }
    }

    /**
     * @return array{id: string, name: string}
     */
    public function create(string $userId, string $name): array
    {
        if ($this->profiles->countByUser($userId) >= $this->config->maxProfilesPerUser) {
            throw YggdrasilException::forbidden(
                sprintf('An account can have at most %d profile(s).', $this->config->maxProfilesPerUser),
            );
        }
        $this->assertNameAvailable($name);

        try {
            $id = $this->profiles->create($userId, $name);
        } catch (PDOException $e) {
            throw self::isDuplicate($e) ? YggdrasilException::conflict('Player name already taken.') : $e;
        }

        return ['id' => $id, 'name' => $name];
    }

    /**
     * @return array{id: string, name: string}
     */
    public function rename(string $userId, string $profileId, string $newName): array
    {
        $profile = $this->profiles->findById($profileId);
        if ($profile === null || $profile['user_id'] !== $userId) {
            throw YggdrasilException::forbidden('You do not own this profile.');
        }
        if ($profile['name'] === $newName) {
            return ['id' => $profileId, 'name' => $newName];
        }

        $lastChange = $this->history->lastChangeAt($profileId);
        $nextAllowed = $lastChange === null ? 0 : $lastChange + $this->config->nameChangeCooldownDays * self::DAY;
        if (time() < $nextAllowed) {
            throw YggdrasilException::forbidden(
                'Name can be changed again after ' . gmdate('Y-m-d\TH:i:s\Z', $nextAllowed) . '.',
            );
        }

        $this->assertNameAvailable($newName, $profileId);

        $this->db->beginTransaction();
        try {
            $this->history->record($profileId, $profile['name']);
            $this->profiles->rename($profileId, $newName);
            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();
            throw self::isDuplicate($e) ? YggdrasilException::conflict('Player name already taken.') : $e;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return ['id' => $profileId, 'name' => $newName];
    }

    private static function isDuplicate(PDOException $e): bool
    {
        return $e->getCode() === '23000';
    }
}
