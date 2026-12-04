<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Security\Citizen\Citizen;
use App\Security\Citizen\CitizenAuthenticator;
use App\Security\Citizen\CitizenFactory;
use App\Security\EmployeeAuthenticator;
use ItkDev\OpenIdConnect\Exception\ValidationException;
use ItkDev\OpenIdConnectBundle\Security\OpenIdConfigurationProviderManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * The part of the login of citizens that the app adds to
 * itk-dev/openid-connect-bundle. The bundle validates the ID token in
 * validateClaims(), so the tests give the claims directly.
 */
final class CitizenAuthenticatorTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testMakesTheCitizenFromTheClaims(): void
    {
        $passport = $this->authenticator(['iss' => 'https://mitid.example.com', 'sub' => 'citizen-anna', 'name' => 'Anna Andersen'])->authenticate(new Request());

        $citizen = $passport->getUser();
        $this->assertInstanceOf(Citizen::class, $citizen);
        $this->assertSame('Anna Andersen', $citizen->getName());
        $this->assertSame([Citizen::ROLE], $citizen->getRoles());
        $this->assertSame($citizen->getUserIdentifier(), $passport->getBadge(UserBadge::class)?->getUserIdentifier());
        $this->assertNotSame('citizen-anna', $citizen->getUserIdentifier());
    }

    public function testChainsTheCauseOfAFailure(): void
    {
        foreach ([new ValidationException('The state does not match.'), new \InvalidArgumentException('The ID token has no "iss" or no "sub" claim.')] as $cause) {
            try {
                $this->authenticator($cause)->authenticate(new Request());
                $this->fail('No exception for '.$cause::class);
            } catch (CustomUserMessageAuthenticationException $exception) {
                $this->assertSame($cause, $exception->getPrevious());
                $this->assertSame($cause->getMessage(), $exception->getMessageKey());
            }
        }
    }

    public function testSendsACitizenWithoutALoginToTheProviderOfTheCitizens(): void
    {
        $this->assertSame('/openidconnect/login/citizen', $this->authenticator([])->start(new Request())->getTargetUrl());
    }

    public function testGoesBackToThePageAfterTheLogin(): void
    {
        $authenticator = $this->authenticator([]);
        $token = new UsernamePasswordToken(new Citizen(str_repeat('a', 64), null), 'citizen');
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));

        $this->assertSame('/contributions', $authenticator->onAuthenticationSuccess($request, $token, 'citizen')->getTargetUrl());

        $request->getSession()->set('_security.citizen.target_path', 'http://localhost/contributions/form');
        $this->assertSame('http://localhost/contributions/form', $authenticator->onAuthenticationSuccess($request, $token, 'citizen')->getTargetUrl());
    }

    public function testEachAuthenticatorAnswersOnlyTheCallbackOfItsProvider(): void
    {
        $citizens = $this->authenticator([]);
        $employees = self::getContainer()->get(EmployeeAuthenticator::class);
        $citizenCallback = Request::create('/contributions/login/callback', 'GET', ['state' => 's', 'code' => 'c']);
        $employeeCallback = Request::create('/openidconnect/callback', 'GET', ['state' => 's', 'code' => 'c']);

        $this->assertTrue($citizens->supports($citizenCallback));
        $this->assertFalse($citizens->supports($employeeCallback));
        $this->assertTrue($employees->supports($employeeCallback));
        $this->assertFalse($employees->supports($citizenCallback));
    }

    /**
     * An authenticator that gives the claims, or throws the exception, in place of the validation of the bundle.
     *
     * @param array<string, mixed>|\Throwable $claims
     */
    private function authenticator(array|\Throwable $claims): CitizenAuthenticator
    {
        $container = self::getContainer();

        return new class($container->get(OpenIdConfigurationProviderManager::class), $container->get(CitizenFactory::class), $container->get(UrlGeneratorInterface::class), $claims) extends CitizenAuthenticator {
            /**
             * @param array<string, mixed>|\Throwable $claims
             */
            public function __construct(OpenIdConfigurationProviderManager $providerManager, CitizenFactory $citizens, UrlGeneratorInterface $urlGenerator, private readonly array|\Throwable $claims)
            {
                parent::__construct($providerManager, $citizens, $urlGenerator);
            }

            protected function validateClaims(Request $request): array
            {
                if ($this->claims instanceof \Throwable) {
                    throw $this->claims;
                }

                return $this->claims;
            }
        };
    }
}
