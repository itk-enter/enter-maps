<?php

declare(strict_types=1);

namespace App\Security\Citizen;

use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * The user provider of the firewall "citizen". The project does not store
 * citizens, so the provider cannot load a citizen. On each request, it gives
 * back the Citizen that the session keeps.
 *
 * @implements UserProviderInterface<Citizen>
 */
final readonly class CitizenUserProvider implements UserProviderInterface
{
    public function refreshUser(UserInterface $user): Citizen
    {
        if (!$user instanceof Citizen) {
            throw new UnsupportedUserException(\sprintf('The provider of citizens does not support "%s".', $user::class));
        }

        return $user;
    }

    public function supportsClass(string $class): bool
    {
        return Citizen::class === $class;
    }

    /**
     * There is no store of citizens. Only CitizenAuthenticator makes a Citizen.
     */
    public function loadUserByIdentifier(string $identifier): never
    {
        $exception = new UserNotFoundException('The project does not store citizens.');
        $exception->setUserIdentifier($identifier);

        throw $exception;
    }
}
