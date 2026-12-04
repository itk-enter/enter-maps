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

    /**
     * @param OpenIdConfigurationProviderManager $providerManager the providers of the bundle, which validate the callback
     * @param CitizenFactory                     $citizens        makes the Citizen from the claims
     * @param UrlGeneratorInterface              $urlGenerator    makes the URLs of the redirects
     */
    public function __construct(
        OpenIdConfigurationProviderManager $providerManager,
        private readonly CitizenFactory $citizens,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
        parent::__construct($providerManager);
    }

    /**
     * Makes the passport of the citizen from the callback of the provider.
     * The firewall calls this method when supports() accepts the request.
     *
     * The bundle validates the ID token, and CitizenFactory makes the Citizen
     * from its claims. The passport has no credentials, because the provider
     * checked the login.
     *
     * @param Request $request the callback, with "state" and "code" in the query
     *
     * @throws CustomUserMessageAuthenticationException if the ID token is not valid, or has no "iss" or no "sub".
     *                                                  The cause of the failure is the previous exception.
     */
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
     * Sends the citizen back to the page that needed the login, or else to
     * the list of contributions. The firewall calls this method after a login
     * that is successful.
     *
     * @param Request        $request      the callback, with the session that holds the page
     * @param TokenInterface $token        the token of the citizen who logged in
     * @param string         $firewallName "citizen"
     */
    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): RedirectResponse
    {
        return $this->createTargetPathRedirect($request, $firewallName, $this->urlGenerator->generate('app_contributions'));
    }

    /**
     * Sends a citizen without a login to the start of the login at the
     * provider "citizen". The firewall calls this method when a page on
     * /contributions needs a login.
     *
     * @param Request                  $request       the request for the page that needs a login
     * @param ?AuthenticationException $authException the cause, if there is one. The method does not use it.
     */
    public function start(Request $request, ?AuthenticationException $authException = null): RedirectResponse
    {
        return new RedirectResponse($this->urlGenerator->generate('itkdev_openid_connect_login', ['providerKey' => self::PROVIDER]));
    }

    /**
     * The providers whose callback this authenticator answers. The bundle
     * calls this method in supports(). Only "citizen", so that the callback
     * of the employees never comes here.
     *
     * @return list<string>
     */
    protected function getSupportedProviderKeys(): array
    {
        return [self::PROVIDER];
    }
}
