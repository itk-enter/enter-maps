<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The routes of the login of citizens that are not in itk-dev/openid-connect-bundle.
 * The firewall "citizen" handles the callback and the logout, so their methods do not run.
 */
#[Route('/contributions')]
final class CitizenLoginController extends AbstractController
{
    /**
     * The provider sends the citizen back here. CitizenAuthenticator handles the request.
     */
    #[Route('/login/callback', name: 'app_citizen_login_callback', methods: [Request::METHOD_GET])]
    public function callback(): never
    {
        throw new \LogicException('CitizenAuthenticator handles the callback of the login.');
    }

    #[Route('/logout', name: 'app_citizen_logout', methods: [Request::METHOD_GET])]
    public function logout(): never
    {
        throw new \LogicException('The firewall handles the logout.');
    }

    #[Route('/logged-out', name: 'app_citizen_logged_out', methods: [Request::METHOD_GET])]
    public function loggedOut(): Response
    {
        return $this->render('contributions/logged_out.html.twig');
    }
}
