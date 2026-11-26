<?php

declare(strict_types=1);

namespace Nexis\Event;

use Nexis\Auth\UserId;
use Nexis\Site\SiteId;

final readonly class UserInvited
{
    public function __construct(
        public SiteId $siteId,
        public string $inviteId,
        public string $email,
        /** Role slug when known, otherwise the role id. */
        public string $role,
        public UserId $actorId,
    ) {
    }
}
