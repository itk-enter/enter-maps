<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Citizen;

use App\Entity\User;
use App\Security\Citizen\Citizen;
use App\Security\Citizen\CitizenUserProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

final class CitizenUserProviderTest extends TestCase
{
    public function testGivesBackTheCitizenOfTheSession(): void
    {
        $citizen = new Citizen(str_repeat('a', 64), 'Anna Andersen');

        $this->assertSame($citizen, new CitizenUserProvider()->refreshUser($citizen));
    }

    public function testSupportsOnlyCitizens(): void
    {
        $provider = new CitizenUserProvider();

        $this->assertTrue($provider->supportsClass(Citizen::class));
        $this->assertFalse($provider->supportsClass(User::class));

        $this->expectException(UnsupportedUserException::class);
        $provider->refreshUser(new User('https://idp.example.com', 'employee'));
    }

    public function testCannotLoadACitizen(): void
    {
        $this->expectException(UserNotFoundException::class);

        new CitizenUserProvider()->loadUserByIdentifier('some-pseudonym');
    }
}
