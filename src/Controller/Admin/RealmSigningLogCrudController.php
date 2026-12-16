<?php

declare(strict_types=1);

/*
 * This file is part of letswifi; a system for easy eduroam device enrollment
 * Copyright: 2023, Paul Dekkers, SURF <paul.dekkers@surf.nl>
 * SPDX-License-Identifier: BSD-3-Clause
 */

namespace App\Controller\Admin;

use App\Controller\Admin\Helper\IndexQueryBuilderHelper;
use App\Controller\Admin\Helper\RealmHelper;
use App\Controller\Admin\Helper\RealmSigningLogHelper;
use App\Entity\Contact;
use App\Entity\RealmSigningLog;
use App\Repository\RealmSigningLogRepository;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Field\FieldInterface;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\BatchActionDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\TextFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Exception;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

class RealmSigningLogCrudController extends AbstractCrudController
{
    private const REVOKE_TOKEN = 'revoke-realm-signing-log';

    /** EasyAdmin's token for a batch action: 'ea-batch-action-' + action name + '-' + entity class */
    private const BATCH_REVOKE       = 'revoke batch';
    private const BATCH_REVOKE_TOKEN = 'ea-batch-action-' . self::BATCH_REVOKE . '-' . RealmSigningLog::class;

    public function __construct(
        private readonly RealmHelper $realmHelper,
        private readonly RealmSigningLogHelper $realmSigningLogHelper,
        private readonly IndexQueryBuilderHelper $indexQueryBuilderHelper,
        private readonly RealmSigningLogRepository $realmSigningLogRepository,
        private readonly AdminUrlGenerator $adminUrlGenerator,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return RealmSigningLog::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            // Checked per row by RealmSigningLogVoter: realm admins only see
            // (and open) accounts of their own realms
            ->setEntityPermission('edit')
            ->setDefaultSort(['expires' => 'DESC'])
            ->setPageTitle('index', 'PseudoAccounts');
    }

    /**
     * @return FieldInterface[]
     * @psalm-return iterable<FieldInterface>
     */
    public function configureFields(string $pageName): iterable
    {
        return [
            IdField::new('serial', 'Serial'),
            TextField::new('requester'),
            TextField::new('subjectWithoutCustomerName', 'PseudoAccount'),
            AssociationField::new('realm')
                ->formatValue(static function ($value, $entity) {
                    return $entity->getRealm()->getRealm();
                }),
            DateTimeField::new('expires', 'ValidUntil')
                ->setFormat('yyyy-MM-dd'),
            BooleanField::new('revoked')
                ->renderAsSwitch(false)
                ->formatValue(static function ($value, $entity) {
                    return (bool) $value;
                }),
        ];
    }

    public function configureActions(Actions $actions): Actions
    {
        $revoke = Action::new('revoke', 'Revoke')
                // A link with a CSRF token, so another site cannot make an
                // admin's browser revoke accounts
                ->linkToUrl(fn (RealmSigningLog $entity): string => $this->adminUrlGenerator
                    ->unsetAll()
                    ->setController(self::class)
                    ->setAction('revokeRealmSigningLog')
                    ->setEntityId($entity->getSerial())
                    ->set('csrfToken', $this->csrfTokenManager->getToken(self::REVOKE_TOKEN)->getValue())
                    ->generateUrl())
                ->addCssClass('confirm-action')
                ->setHtmlAttributes([
                    'data-bs-toggle' => 'modal',
                    'data-bs-target' => '#modal-confirm',
                ])
                ->displayIf(static function ($entity) {
                    return !$entity->getRevoked();
                });

        return parent::configureActions($actions)
            ->disable(Action::EDIT)
            ->disable(Action::NEW)
            ->disable(Action::DELETE)
            ->add(Crud::PAGE_INDEX, $revoke)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->addBatchAction(Action::new(self::BATCH_REVOKE, 'Revoke batch')
            ->linkToCrudAction('revokeRealmSigningLogBatch')
            ->addCssClass('btn btn-primary')
            ->setIcon('fa fa-user-check'));
    }

    public function configureAssets(Assets $assets): Assets
    {
        $assets->addWebpackEncoreEntry('app');

        return parent::configureAssets($assets);
    }

    /** @throws Exception */
    public function configureFilters(Filters $filters): Filters
    {
        return parent::configureFilters($filters)
            ->add(ChoiceFilter::new('realm')
                ->setChoices($this->getRealmsChoicesOfUser()))
            ->add(TextFilter::new('requester', 'Requester'))
            ->add(TextFilter::new('sub', 'Subject'))
            ->add(DateTimeFilter::new('expires', 'ValidUntil'));
    }

    public function createIndexQueryBuilder(
        SearchDto $searchDto,
        EntityDto $entityDto,
        FieldCollection $fields,
        FilterCollection $filters,
    ): QueryBuilder {
        $queryBuilder = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        $queryBuilder = $this->indexQueryBuilderHelper->hideLongExpired($queryBuilder, 'expires');

        if (
            $this->getUser() !== null &&
            $this->getUser() instanceof Contact
        ) {
            return $this->indexQueryBuilderHelper->buildRealmQuery(
                $queryBuilder,
                $this->getUser()->getRoles(),
                $this->getUser()->getId(),
            );
        }

        return $queryBuilder;
    }

    /**
     * LinkToCrudAction to revoke one realm signing log, configured at configureAction
     */
    public function revokeRealmSigningLog(AdminContext $context): Response
    {
        if (!$this->isCsrfTokenValid(self::REVOKE_TOKEN, (string) $context->getRequest()->query->get('csrfToken'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }

        $entity = $context->getEntity()->getInstance();
        $this->denyAccessUnlessGranted('edit', $entity);

        $this->realmSigningLogHelper->revoke($entity);

        if ($context->getRequest()->headers->get('referer') !== null) {
            return $this->redirect($context->getRequest()->headers->get('referer'));
        }

        return $this->redirectToRoute('overview');
    }

    /**
     * LinkToCrudAction to revoke multiple (batch) realm signing logs, configured at configureActions
     */
    public function revokeRealmSigningLogBatch(BatchActionDto $batchActionDto): Response
    {
        if (!$this->isCsrfTokenValid(self::BATCH_REVOKE_TOKEN, $batchActionDto->getCsrfToken())) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }

        // Check every account before revoking any: realm admins may only
        // revoke accounts of their own realms
        $entities = [];
        foreach ($batchActionDto->getEntityIds() as $id) {
            $entity = $this->realmSigningLogRepository->find((int) $id);
            if ($entity === null) {
                continue;
            }

            $this->denyAccessUnlessGranted('edit', $entity);
            $entities[] = $entity;
        }

        $this->realmSigningLogHelper->revokeBatch($entities);

        return $this->redirect($batchActionDto->getReferrerUrl());
    }

    /** @return array<string> */
    private function getRealmsChoicesOfUser(): array
    {
        if ($this->isGranted('ROLE_SUPER_ADMIN')) {
            return $this->realmHelper->getAllRealms();
        }

        if (
            $this->getUser() !== null &&
            $this->getUser() instanceof Contact
        ) {
            return $this->realmHelper->getUserRealms($this->getUser());
        }

        return [];
    }
}
