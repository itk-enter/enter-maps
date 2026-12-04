<?php

declare(strict_types=1);

namespace App\Security\Citizen;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * A citizen who logged in with MitID on /contributions. The project does not
 * store the citizen. Only the session keeps this object, until the logout or
 * the end of the session.
 *
 * The identifier is a pseudonym, not the "sub" claim of the provider. See
 * CitizenFactory. Do not show the pseudonym to the citizen.
 */
final readonly class Citizen implements UserInterface
{
    /**
     * The role that /contributions needs. config/packages/security.yaml uses
     * it with "!php/const".
     */
    public const string ROLE = 'ROLE_CITIZEN';

    /**
     * @param non-empty-string $pseudonym the pseudonym from CitizenFactory
     * @param ?string          $name      the full name, or null if the provider did not give one
     */
    public function __construct(
        private string $pseudonym,
        private ?string $name,
    ) {
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * @return non-empty-string
     */
    public function getUserIdentifier(): string
    {
        return $this->pseudonym;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        return [self::ROLE];
    }
}
