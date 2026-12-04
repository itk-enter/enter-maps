<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The pages of a citizen who logged in with MitID: the contributions and the form.
 */
#[Route('/contributions')]
final class ContributionController extends AbstractController
{
    /**
     * The list of the contributions of the citizen. The project does not read
     * contributions from Enter, so the list is empty.
     */
    #[Route('', name: 'app_contributions', methods: [Request::METHOD_GET])]
    public function index(): Response
    {
        return $this->render('contributions/index.html.twig', ['contributions' => []]);
    }

    #[Route('/form', name: 'app_contribution_form', methods: [Request::METHOD_GET])]
    public function form(): Response
    {
        return $this->render('contributions/form.html.twig');
    }
}
