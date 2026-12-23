<?php

namespace App\Service;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class UserService
{
    public function __construct(
        #[Autowire(env: 'STRICHLISTE_USER_STALE_PERIOD')] private readonly string $stalePeriod,
    ) {
    }

    public function isActive(User $user): bool
    {
        $staleDateTime = $this->getStaleDateTime();
        if ($staleDateTime) {
            return null !== $user->getUpdated() && $user->getUpdated() >= $staleDateTime;
        }

        return true;
    }

    public function getStaleDateTime(): ?\DateTime
    {
        if ('' === $this->stalePeriod) {
            return null;
        }

        return new \DateTime()->sub(\DateInterval::createFromDateString($this->stalePeriod));
    }
}
