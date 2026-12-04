<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Citizen;

use App\Security\Citizen\Citizen;
use App\Security\Citizen\CitizenFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CitizenFactoryTest extends TestCase
{
    private const string ISSUER = 'https://mitid.example.com';

    public function testGivesTheSameCitizenTheSamePseudonymAtEachLogin(): void
    {
        $factory = new CitizenFactory('key-1');

        $first = $factory->fromClaims(['iss' => self::ISSUER, 'sub' => 'citizen-anna', 'name' => 'Anna Andersen']);
        $second = $factory->fromClaims(['iss' => self::ISSUER, 'sub' => 'citizen-anna']);

        $this->assertSame($first->getUserIdentifier(), $second->getUserIdentifier());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first->getUserIdentifier());
        $this->assertSame([Citizen::ROLE], $first->getRoles());
    }

    public function testDoesNotUseTheSubClaimAsThePseudonym(): void
    {
        $citizen = new CitizenFactory('key-1')->fromClaims(['iss' => self::ISSUER, 'sub' => 'citizen-anna']);

        $this->assertStringNotContainsString('citizen-anna', $citizen->getUserIdentifier());
        $this->assertSame(hash_hmac('sha256', self::ISSUER."\ncitizen-anna", 'key-1'), $citizen->getUserIdentifier());
    }

    public function testGivesADifferentPseudonymForAnotherCitizenIssuerOrKey(): void
    {
        $pseudonym = static fn (string $key, string $issuer, string $subject): string => new CitizenFactory($key)->fromClaims(['iss' => $issuer, 'sub' => $subject])->getUserIdentifier();

        $anna = $pseudonym('key-1', self::ISSUER, 'citizen-anna');

        $this->assertNotSame($anna, $pseudonym('key-1', self::ISSUER, 'citizen-bo'));
        $this->assertNotSame($anna, $pseudonym('key-1', 'https://other.example.com', 'citizen-anna'));
        $this->assertNotSame($anna, $pseudonym('key-2', self::ISSUER, 'citizen-anna'));
    }

    public function testKeepsOnlyTheNameOfTheOtherClaims(): void
    {
        $citizen = new CitizenFactory('key-1')->fromClaims(['iss' => self::ISSUER, 'sub' => 'citizen-anna', 'name' => '  Anna Andersen ', 'cpr' => '6101801234']);

        $this->assertSame('Anna Andersen', $citizen->getName());
        $this->assertStringNotContainsString('6101801234', serialize($citizen));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function namesThatAreNotThere(): iterable
    {
        yield 'no claim' => [null];
        yield 'empty' => [''];
        yield 'only spaces' => ['   '];
        yield 'not text' => [['Anna']];
    }

    #[DataProvider('namesThatAreNotThere')]
    public function testAcceptsACitizenWithoutAName(mixed $name): void
    {
        $claims = ['iss' => self::ISSUER, 'sub' => 'citizen-bo'];
        if (null !== $name) {
            $claims['name'] = $name;
        }

        $this->assertNull(new CitizenFactory('key-1')->fromClaims($claims)->getName());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function claimsWithoutAnIdentity(): iterable
    {
        yield 'no sub' => [['iss' => self::ISSUER]];
        yield 'empty sub' => [['iss' => self::ISSUER, 'sub' => '']];
        yield 'no iss' => [['sub' => 'citizen-anna']];
        yield 'sub not text' => [['iss' => self::ISSUER, 'sub' => 42]];
    }

    /**
     * @param array<string, mixed> $claims
     */
    #[DataProvider('claimsWithoutAnIdentity')]
    public function testRefusesClaimsWithoutAnIssuerAndASubject(array $claims): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new CitizenFactory('key-1')->fromClaims($claims);
    }

    public function testRefusesAnEmptyKey(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('CITIZEN_PSEUDONYM_SECRET');

        new CitizenFactory('')->fromClaims(['iss' => self::ISSUER, 'sub' => 'citizen-anna']);
    }
}
