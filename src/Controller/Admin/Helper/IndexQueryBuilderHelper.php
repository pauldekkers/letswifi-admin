<?php

declare(strict_types=1);

/*
 * This file is part of letswifi; a system for easy eduroam device enrollment
 * Copyright: 2023, Paul Dekkers, SURF <paul.dekkers@surf.nl>
 * SPDX-License-Identifier: BSD-3-Clause
 */

namespace App\Controller\Admin\Helper;

use App\Entity\Realm;
use App\Entity\RealmContact;
use DateTime;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;

use function in_array;

class IndexQueryBuilderHelper
{
    /** Accounts that expired longer ago than this are not shown. */
    public const HIDE_EXPIRED_AFTER = '6 months';

    public function __construct()
    {
    }

    /** @param array<string> $roles */
    public function buildRealmQuery(
        QueryBuilder $queryBuilder,
        array $roles,
        int $userId,
    ): QueryBuilder {
        if (in_array('ROLE_SUPER_ADMIN', $roles, true)) {
            return $queryBuilder;
        }

        $queryBuilder
            ->join(Realm::class, 'r', 'WITH', 'entity.realm = r.realm')
            ->join(RealmContact::class, 'rc', 'WITH', 'r.realm = rc.realm')
            ->andWhere('rc.contact = :id')
            ->setParameter('id', $userId);

        return $queryBuilder;
    }

    /**
     * Leave out rows where $field (a date) is more than HIDE_EXPIRED_AFTER in
     * the past, like SQL "$field > NOW() - INTERVAL 6 MONTH". DQL has no
     * INTERVAL, so the cutoff is calculated here.
     */
    public function hideLongExpired(QueryBuilder $queryBuilder, string $field): QueryBuilder
    {
        $alias = $queryBuilder->getRootAliases()[0];

        return $queryBuilder
            ->andWhere($alias . '.' . $field . ' > :expiredCutoff')
            ->setParameter('expiredCutoff', new DateTime('-' . self::HIDE_EXPIRED_AFTER), Types::DATETIME_MUTABLE);
    }
}
