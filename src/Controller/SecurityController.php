<?php

declare(strict_types=1);

/*
 * This file is part of letswifi; a system for easy eduroam device enrollment
 * Copyright: 2023, Paul Dekkers, SURF <paul.dekkers@surf.nl>
 * SPDX-License-Identifier: BSD-3-Clause
 */

namespace App\Controller;

use LogicException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class SecurityController extends AbstractController
{
    /**
     * Authentication happens in the web server (Shibboleth, REMOTE_USER), so
     * there is no login form: once the request reaches Symfony the user is
     * either authenticated already or not allowed in at all.
     */
    #[Route(path: '/login', name: 'app_login')]
    public function login(): Response
    {
        return $this->redirectToRoute('overview');
    }

    #[Route(path: '/logout', name: 'app_logout')]
    public function logout(): void
    {
        throw new LogicException('This method can be blank - ' .
            ' it will be intercepted by the logout key on your firewall.');
    }
}
