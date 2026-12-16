<?php

declare(strict_types=1);

/*
 * This file is part of letswifi; a system for easy eduroam device enrollment
 * Copyright: 2023, Paul Dekkers, SURF <paul.dekkers@surf.nl>
 * SPDX-License-Identifier: BSD-3-Clause
 */

namespace App\Controller\Admin\Helper;

use App\Entity\RealmSigningLog;
use App\Repository\RealmSigningLogRepository;

class RealmSigningLogHelper
{
    public function __construct(private readonly RealmSigningLogRepository $realmSigningLogRepository)
    {
    }

    public function revoke(RealmSigningLog $realmSigningLog): void
    {
        $this->realmSigningLogRepository->revoke($realmSigningLog, true);
    }

    /** @param array<RealmSigningLog> $realmSigningLogs */
    public function revokeBatch(array $realmSigningLogs): void
    {
        foreach ($realmSigningLogs as $realmSigningLog) {
            $this->realmSigningLogRepository->revoke($realmSigningLog);
        }

        $this->realmSigningLogRepository->flush();
    }
}
