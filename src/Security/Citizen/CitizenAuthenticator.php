<?php

declare(strict_types=1);

namespace App\Security\Citizen;

use ItkDev\OpenIdConnect\Exception\OpenIdConnectExceptionInterface;
use ItkDev\OpenIdConnectBundle\Exception\OpenIdConnectBundleExceptionInterface;
use ItkDev\OpenIdConnectBundle\Security\OpenIdConfigurationProviderManager;
use ItkDev\OpenIdConnectBundle\Security\OpenIdLoginAuthenticator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * The login of the citizens with MitID, with OpenID Connect on
 * itk-dev/openid-connect-bundle. The bundle runs the authorization code flow
 * with PKCE, and validates the ID token. This class makes the Citizen from the
 * claims (see CitizenFactory), and sends a citizen without a login to the
 * provider.
 *
 * The class answers only the callback of the provider "citizen". The class
 * keeps no data of a request in a property, because one instance serves all
 * requests.
 */
class CitizenAuthenticator extends OpenIdLoginAuthenticator
{
    /**
     * The key of the provider in config/packages/itkdev_openid_connect.yaml.
     */
    public const string PROVIDER = 'citizen';

    public function __construct(
        OpenIdConfigurationProviderManager $providerManager,
        private readonly CitizenFactory $citizens,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
        parent::__construct($providerManager);
    }

    public function authenticate(Request $request): Passport
    {
        try {
            $citizen = $this->citizens->fromClaims($this->validateClaims($request));
        } catch (OpenIdConnectExceptionInterface|OpenIdConnectBundleExceptionInterface|\InvalidArgumentException $exception) {
            // The bundle reads the cause, so it must be chained.
            throw new CustomUserMessageAuthenticationException($exception->getMessage(), code: (int) $exception->getCode(), previous: $exception);
        }

        return new SelfValidatingPassport(new UserBadge($citizen->getUserIdentifier(), static fn (): Citizen => $citizen));
    }

    /**
     * Back to the page that needed the login, or else the list of contributions.
     */
    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): RedirectResponse
    {
        return $this->createTargetPathRedirect($request, $firewallName, $this->urlGenerator->generate('app_contributions'));
    }

    public function start(Request $request, ?AuthenticationException $authException = null): RedirectResponse
    {
        return new RedirectResponse($this->urlGenerator->generate('itkdev_openid_connect_login', ['providerKey' => self::PROVIDER]));
    }

    /**
     * @return list<string>
     */
    protected function getSupportedProviderKeys(): array
    {
        return [self::PROVIDER];
    }
}
