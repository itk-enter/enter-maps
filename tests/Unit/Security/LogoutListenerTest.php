<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\LogoutListener;
use ItkDev\OpenIdConnect\Security\OpenIdConfigurationProvider;
use ItkDev\OpenIdConnectBundle\Exception\InvalidProviderException;
use ItkDev\OpenIdConnectBundle\Security\OpenIdConfigurationProviderManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;

final class LogoutListenerTest extends TestCase
{
    public function testLogsAnEmployeeOutAtTheProviderOfTheEmployees(): void
    {
        $provider = $this->createMock(OpenIdConfigurationProvider::class);
        $provider->expects($this->once())->method('getEndSessionUrl')->with('https://maps.example.com/logged-out')
            ->willReturn('https://idp.example.com/logout?post_logout_redirect_uri=x');
        $manager = $this->createMock(OpenIdConfigurationProviderManager::class);
        $manager->expects($this->once())->method('getProvider')->with('employee')->willReturn($provider);

        $this->assertSame('https://idp.example.com/logout?post_logout_redirect_uri=x', $this->logout($manager, 'onEmployeeLogout', 'app_logged_out'));
    }

    public function testLogsACitizenOutAtTheProviderOfTheCitizens(): void
    {
        $provider = $this->createMock(OpenIdConfigurationProvider::class);
        $provider->expects($this->once())->method('getEndSessionUrl')->with('https://maps.example.com/logged-out')
            ->willReturn('https://mitid.example.com/logout');
        $manager = $this->createMock(OpenIdConfigurationProviderManager::class);
        $manager->expects($this->once())->method('getProvider')->with('citizen')->willReturn($provider);

        $this->assertSame('https://mitid.example.com/logout', $this->logout($manager, 'onCitizenLogout', 'app_citizen_logged_out'));
    }

    public function testGoesToThePageOfTheLogoutIfTheProviderIsNotThere(): void
    {
        $manager = $this->createStub(OpenIdConfigurationProviderManager::class);
        $manager->method('getProvider')->willThrowException(new InvalidProviderException('No provider'));

        $this->assertSame('https://maps.example.com/logged-out', $this->logout($manager, 'onEmployeeLogout', 'app_logged_out'));
        $this->assertSame('https://maps.example.com/logged-out', $this->logout($manager, 'onCitizenLogout', 'app_citizen_logged_out'));
    }

    /**
     * @param 'onEmployeeLogout'|'onCitizenLogout' $method
     */
    private function logout(OpenIdConfigurationProviderManager $manager, string $method, string $loggedOutRoute): string
    {
        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->expects($this->once())->method('generate')->with($loggedOutRoute)->willReturn('https://maps.example.com/logged-out');
        $event = new LogoutEvent(new Request(), null);

        new LogoutListener($manager, $urlGenerator)->{$method}($event);

        $response = $event->getResponse();
        $this->assertInstanceOf(RedirectResponse::class, $response);

        return $response->getTargetUrl();
    }
}
