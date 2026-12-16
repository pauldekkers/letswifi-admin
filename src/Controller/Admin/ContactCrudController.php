<?php

declare(strict_types=1);

/*
 * This file is part of letswifi; a system for easy eduroam device enrollment
 * Copyright: 2023, Paul Dekkers, SURF <paul.dekkers@surf.nl>
 * SPDX-License-Identifier: BSD-3-Clause
 */

namespace App\Controller\Admin;

use App\Entity\Contact;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Field\FieldInterface;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// Super admins only: the whole page, not just the menu item
#[IsGranted('ROLE_SUPER_ADMIN')]
class ContactCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Contact::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityPermission('ROLE_SUPER_ADMIN')
            ->setPageTitle('index', 'Admins');
    }

    /**
     * Admins log in through Shibboleth, which hands their identifier to the
     * application in REMOTE_USER; that is all an admin needs, the name is
     * optional. There are no passwords.
     *
     * @return FieldInterface[]
     * @psalm-return iterable<FieldInterface>
     */
    public function configureFields(string $pageName): iterable
    {
        return [
            TextField::new('userId')
                ->setLabel('User ID')
                ->setHelp('As Shibboleth sends it in REMOTE_USER, e.g. the eduPersonPrincipalName user@example.org'),
            TextField::new('nameId')
                ->setLabel('Name')
                ->setRequired(false)
                // An empty field is stored as '' (the column is NOT NULL)
                ->setFormTypeOption('empty_data', ''),
            BooleanField::new('SuperAdmin')
                ->setLabel('Super admin'),
        ];
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::SAVE_AND_CONTINUE)
            ->add(Crud::PAGE_EDIT, Action::INDEX);
    }
}
