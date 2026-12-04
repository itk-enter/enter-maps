<?php

declare(strict_types=1);

namespace App\Security;

use App\Security\Citizen\CitizenAuthenticator;
use ItkDev\OpenIdConnect\Exception\OpenIdConnectExceptionInterface;
use ItkDev\OpenIdConnectBundle\Exception\OpenIdConnectBundleExceptionInterface;
use ItkDev\OpenIdConnectBundle\Security\OpenIdConfigurationProviderManager;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Logs the user out at the provider too. Else the provider would log the
 * user in again at once on the next visit. The provider sends the user back
 * to the page that tells that the user is logged out. If the provider does
 * not answer, the user goes to that page at once.
 *
 * Each firewall has its own dispatcher of events, so each method gets only
 * the logout of its firewall: "main" for the employees and "citizen" for the
 * citizens.
 */
final readonly class LogoutListener
{
    public function __construct(
        private OpenIdConfigurationProviderManager $providerManager,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[AsEventListener(dispatcher: 'security.event_dispatcher.main')]
    public function onEmployeeLogout(LogoutEvent $event): void
    {
        $this->logOut($event, EmployeeAuthenticator::PROVIDER, 'app_logged_out');
    }

    #[AsEventListener(dispatcher: 'security.event_dispatcher.citizen')]
    public function onCitizenLogout(LogoutEvent $event): void
    {
        $this->logOut($event, CitizenAuthenticator::PROVIDER, 'app_citizen_logged_out');
    }

    private function logOut(LogoutEvent $event, string $providerKey, string $loggedOutRoute): void
    {
        $loggedOut = $this->urlGenerator->generate($loggedOutRoute, [], UrlGeneratorInterface::ABSOLUTE_URL);

        try {
            $url = $this->providerManager->getProvider($providerKey)->getEndSessionUrl($loggedOut);
        } catch (OpenIdConnectExceptionInterface|OpenIdConnectBundleExceptionInterface) {
            $url = $loggedOut;
        }

        $event->setResponse(new RedirectResponse($url));
    }
}
