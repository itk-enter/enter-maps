<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Role;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Security\Citizen\Citizen;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Logs a test client in as an employee or a citizen, without the login flow
 * of the provider. The tests of the authenticators test that flow.
 *
 * Example:
 *
 *     Database::reset($entityManager);
 *     OidcTestLogin::asEmployee($client);
 *
 *     OidcTestLogin::asCitizen($client, name: null);
 */
final class OidcTestLogin
{
    /**
     * The user has the role of an employee, but no time of a login, because
     * the user did not log in at the provider. The user is stored, because the
     * session loads it from the database on each request. Call it after
     * Database::reset().
     */
    public static function asEmployee(KernelBrowser $client): User
    {
        $user = new User('https://idp.example.com', 'employee');
        $user->update('Medarbejder', 'employee@example.com', [Role::EMPLOYEE]);
        $client->getContainer()->get(UserRepository::class)->save($user);
        $client->loginUser($user, 'main');

        return $user;
    }

    /**
     * Logs the client in as a citizen on the firewall "citizen". The project
     * does not store citizens, so this needs no database.
     */
    public static function asCitizen(KernelBrowser $client, ?string $name = 'Anna Andersen'): Citizen
    {
        $citizen = new Citizen(str_repeat('a', 64), $name);
        $client->loginUser($citizen, 'citizen');

        return $citizen;
    }
}
