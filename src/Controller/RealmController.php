<?php

declare(strict_types=1);

/*
 * This file is part of letswifi; a system for easy eduroam device enrollment
 * Copyright: 2023, Paul Dekkers, SURF <paul.dekkers@surf.nl>
 * SPDX-License-Identifier: BSD-3-Clause
 */

namespace App\Controller;

use App\Application\Command\SaveRealmCommand;
use App\Application\CommandHandler\SaveRealmCommandHandler;
use App\Application\Factory\SaveRealmCommandFactory;
use App\Controller\Admin\RealmCrudController;
use App\Form\Entity\RealmType;
use App\Repository\RealmRepository;
use App\Security\Voter\RealmVoter;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

use function array_key_exists;
use function is_array;
use function is_string;
use function str_starts_with;

class RealmController extends AbstractController
{
    public function __construct(
        private readonly FormFactoryInterface $formFactory,
        private readonly SaveRealmCommandFactory $saveRealmCommandFactory,
        private readonly RealmRepository $realmRepository,
        private readonly SaveRealmCommandHandler $saveRealmCommandHandler,
        private readonly AdminUrlGenerator $adminUrlGenerator,
    ) {
    }

    #[Route('/realm', name: 'app_realm')]
    public function editAction(
        Request $request,
    ): Response {
        $entityId = $this->getRouteParameter($request, 'entityId');
        $referrer = $this->getReturnUrl($this->getRouteParameter($request, 'referrer'));

        $entity = $entityId === '' ? null : $this->realmRepository->find($entityId);
        if ($entity === null) {
            return $this->redirect($referrer);
        }

        // Only super admins and the admins of this realm (RealmVoter)
        $this->denyAccessUnlessGranted(RealmVoter::EDIT, $entity);

        $realmCommand = $this->saveRealmCommandFactory->buildRealmCommandByRealm($entity);

        $form = $this->formFactory->create(RealmType::class, $realmCommand);

        $form->handleRequest($request);
        if ($form->isSubmitted()) {
            if ($form->isValid()) {
                $command = $form->getData();
                if ($this->isSaveAction($request)) {
                    if ($command instanceof SaveRealmCommand) {
                        $this->saveRealm($command);
                    }
                }

                return $this->redirect($referrer);
            } else {
                $this->addFlash('error', 'FormDidNotPassValidation');
            }
        }

        return $this->render('bundles/EasyAdminBundle/realm.html.twig', [
            'form' => $form->createView(),
            'title' => 'Realm',
        ]);
    }

    /**
     * Where to go after saving or cancelling: the given referrer if it is a
     * page on this site, otherwise the realm list. EasyAdmin no longer adds a
     * referrer to its URLs, and a full URL must not be followed (that would
     * be an open redirect).
     */
    private function getReturnUrl(string $referrer): string
    {
        $isLocalPath = str_starts_with($referrer, '/')
            && !str_starts_with($referrer, '//')
            && !str_starts_with($referrer, '/\\');
        if ($isLocalPath) {
            return $referrer;
        }

        return $this->adminUrlGenerator
            ->unsetAll()
            ->setController(RealmCrudController::class)
            ->setAction(Action::INDEX)
            ->generateUrl();
    }

    private function getRouteParameter(Request $request, string $parameterName): string
    {
        $routeParams = $request->query->getIterator();

        foreach ($routeParams as $parameter) {
            if (!is_array($parameter) || (!array_key_exists($parameterName, $parameter))) {
                continue;
            }

            if (is_string($parameter[$parameterName])) {
                return $parameter[$parameterName];
            }
        }

        return '';
    }

    private function saveRealm(
        SaveRealmCommand $saveRealmCommand,
    ): void {
        $this->saveRealmCommandHandler->save($saveRealmCommand);
    }

    private function isSaveAction(Request $request): bool
    {
        return $request->request->get('save') === 'save';
    }
}
