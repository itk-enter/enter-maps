<?php

declare(strict_types=1);

namespace App\Security\Citizen;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Makes the Citizen of a login from the claims of the ID token. It uses only
 * the claims "iss", "sub" and "name", and ignores all other claims.
 *
 * The pseudonym is an HMAC-SHA256 of the issuer and the "sub" claim, with the
 * key in CITIZEN_PSEUDONYM_SECRET. OpenID Connect keeps "sub" the same for a
 * person, so the same citizen gets the same pseudonym at each login. Without
 * the key, nobody can find the "sub" claim from the pseudonym. The project
 * uses the pseudonym, and never the "sub" claim, to find the contributions of
 * a citizen.
 */
final readonly class CitizenFactory
{
    /**
     * @param string $pseudonymKey the key of the HMAC, from CITIZEN_PSEUDONYM_SECRET. It must not be empty.
     */
    public function __construct(
        #[Autowire(env: 'CITIZEN_PSEUDONYM_SECRET')]
        private string $pseudonymKey,
    ) {
    }

    /**
     * Makes the Citizen of a login. CitizenAuthenticator calls this method
     * with the claims of the ID token.
     *
     * The Citizen gets the pseudonym of "iss" and "sub", and the name from
     * "name". If "name" is not there, is empty or is not text, the Citizen has
     * no name. The method ignores all other claims.
     *
     * @param array<string, mixed> $claims the claims of the ID token, which the bundle validated
     *
     * @throws \InvalidArgumentException if the claims have no "iss" or no "sub"
     * @throws \LogicException           if CITIZEN_PSEUDONYM_SECRET is empty
     */
    public function fromClaims(array $claims): Citizen
    {
        $issuer = $claims['iss'] ?? null;
        $subject = $claims['sub'] ?? null;
        if (!\is_string($issuer) || '' === $issuer || !\is_string($subject) || '' === $subject) {
            throw new \InvalidArgumentException('The ID token has no "iss" or no "sub" claim.');
        }

        $name = $claims['name'] ?? null;

        return new Citizen(
            $this->pseudonym($issuer, $subject),
            \is_string($name) && '' !== trim($name) ? trim($name) : null,
        );
    }

    /**
     * Makes the pseudonym: an HMAC-SHA256 of the issuer and the subject, with
     * the key of the class. A line break separates the issuer and the
     * subject, so that two different pairs cannot give the same text.
     *
     * @param string $issuer  the "iss" claim
     * @param string $subject the "sub" claim
     *
     * @return non-empty-string 64 hexadecimal characters
     *
     * @throws \LogicException if the key is empty
     */
    private function pseudonym(string $issuer, string $subject): string
    {
        if ('' === $this->pseudonymKey) {
            throw new \LogicException('CITIZEN_PSEUDONYM_SECRET is empty. Set a long random value in .env.local.');
        }

        return hash_hmac('sha256', $issuer."\n".$subject, $this->pseudonymKey);
    }
}
