<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Controller\CitizenLoginController;
use App\Tests\Support\Database;
use App\Tests\Support\OidcTestLogin;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The pages of a citizen on /contributions, and the login of citizens. The
 * provider does not answer in the tests (CITIZEN_OIDC_METADATA_URL in .env.test).
 */
final class ContributionControllerTest extends WebTestCase
{
    private KernelBrowser $browser;

    protected function setUp(): void
    {
        $this->browser = self::createClient();
    }

    public function testSendsACitizenWithoutALoginToTheProviderOfTheCitizens(): void
    {
        foreach (['/contributions', '/contributions/form'] as $path) {
            $this->browser->request('GET', $path);

            $this->assertResponseRedirects('/openidconnect/login/citizen', message: $path);
        }
    }

    public function testShowsTheListOfContributionsAndTheNameOfTheCitizen(): void
    {
        OidcTestLogin::asCitizen($this->browser);

        $crawler = $this->browser->request('GET', '/contributions');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('h1', 'Mine bidrag');
        $this->assertSelectorTextSame('main h2', 'Dine bidrag');
        $this->assertSelectorTextContains('main', 'Du har ikke oprettet eller ændret noget endnu.');
        $this->assertSame('/contributions/form', $crawler->selectLink('Nyt bidrag')->attr('href'));
        $this->assertStringContainsString('Anna Andersen', $crawler->filter('header')->text());
        $this->assertSame('/contributions/logout', $crawler->filter('header')->selectLink('Log ud')->attr('href'));
    }

    public function testShowsATextInPlaceOfTheNameOfACitizenWithoutAName(): void
    {
        $citizen = OidcTestLogin::asCitizen($this->browser, name: null);

        $crawler = $this->browser->request('GET', '/contributions');

        $this->assertResponseIsSuccessful();
        $header = $crawler->filter('header')->text();
        $this->assertStringContainsString('Du er logget ind', $header);
        $this->assertStringNotContainsString($citizen->getUserIdentifier(), $this->browser->getResponse()->getContent() ?: '');
    }

    public function testShowsThePageOfTheForm(): void
    {
        OidcTestLogin::asCitizen($this->browser);

        $crawler = $this->browser->request('GET', '/contributions/form');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('h1', 'Nyt bidrag');
        $this->assertSelectorTextContains('main', 'Formularen kommer her.');
        $this->assertSame('/contributions', $crawler->selectLink('Tilbage til dine bidrag')->attr('href'));
    }

    public function testKeepsTheLoginsOfCitizensAndEmployeesApart(): void
    {
        Database::reset(self::getContainer()->get(EntityManagerInterface::class));
        OidcTestLogin::asEmployee($this->browser);
        $this->browser->request('GET', '/contributions');
        $this->assertResponseRedirects('/openidconnect/login/citizen');

        $this->browser->getCookieJar()->clear();
        OidcTestLogin::asCitizen($this->browser);
        $this->browser->request('GET', '/builder');
        $this->assertResponseRedirects('/openidconnect/login/employee');
    }

    public function testShowsALinkToTheContributionsOnTheFrontPage(): void
    {
        $crawler = $this->browser->request('GET', '/');

        $this->assertResponseIsSuccessful();
        $this->assertCount(2, $crawler->filter('main article'));
        $this->assertSame('/contributions', $crawler->selectLink('Se dine bidrag')->attr('href'));
    }

    public function testLogsOutAndGoesToThePageOfTheLogoutIfTheProviderDoesNotAnswer(): void
    {
        OidcTestLogin::asCitizen($this->browser);
        $this->browser->request('GET', '/contributions');
        $this->assertResponseIsSuccessful();

        $this->browser->request('GET', '/contributions/logout');

        $this->assertResponseRedirects('http://localhost/contributions/logged-out');
        $this->browser->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('h1', 'Du er logget ud');
        $this->assertSame('/openidconnect/login/citizen', $this->browser->getCrawler()->selectLink('Log ind')->attr('href'));
        $this->assertSame('/', $this->browser->getCrawler()->selectLink('Til forsiden')->attr('href'));
        $this->browser->request('GET', '/contributions');
        $this->assertResponseRedirects('/openidconnect/login/citizen');
    }

    public function testLeavesTheCallbackAndTheLogoutToTheFirewall(): void
    {
        $controller = self::getContainer()->get(CitizenLoginController::class);

        foreach (['callback', 'logout'] as $method) {
            try {
                $controller->{$method}();
                $this->fail($method);
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
