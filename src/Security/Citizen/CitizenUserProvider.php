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
    /**
     * Gives back the Citizen of the session, with no change. The firewall
     * calls this method on each request, after it reads the token from the
     * session.
     *
     * @param UserInterface $user the user of the token in the session
     *
     * @throws UnsupportedUserException if the user is not a Citizen
     */
    public function refreshUser(UserInterface $user): Citizen
    {
        if (!$user instanceof Citizen) {
            throw new UnsupportedUserException(\sprintf('The provider of citizens does not support "%s".', $user::class));
        }

        return $user;
    }

    /**
     * Tells if this provider can refresh a user of the class. Symfony calls
     * this method to find the provider of the user in the session.
     *
     * @param string $class the class of the user
     *
     * @return bool true only for Citizen
     */
    public function supportsClass(string $class): bool
    {
        return Citizen::class === $class;
    }

    /**
     * Always fails. There is no store of citizens, and only
     * CitizenAuthenticator makes a Citizen. Symfony calls this method only
     * for a feature that loads a user from its identifier, for example
     * "switch user". The firewall "citizen" does not use such a feature.
     *
     * @param string $identifier the pseudonym of a citizen
     *
     * @throws UserNotFoundException always
     */
    public function loadUserByIdentifier(string $identifier): never
    {
        $exception = new UserNotFoundException('The project does not store citizens.');
        $exception->setUserIdentifier($identifier);

        throw $exception;
    }
}
