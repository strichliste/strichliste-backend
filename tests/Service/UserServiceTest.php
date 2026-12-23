<?php

namespace App\Tests\Service;

use App\Entity\User;
use App\Service\UserService;
use PHPUnit\Framework\TestCase;

class UserServiceTest extends TestCase
{
    private function userUpdatedAt(\DateTime $updated): User
    {
        $user = new User();
        $user->setName('subject');
        $user->setUpdated($updated);

        return $user;
    }

    public function testUserWithinStalePeriodIsActive(): void
    {
        $service = new UserService('10 day');
        // updated 5 days ago — comfortably inside the 10 day window
        $user = $this->userUpdatedAt(new \DateTime('-5 day'));

        self::assertTrue($service->isActive($user));
    }

    public function testUserJustOutsideStalePeriodIsInactive(): void
    {
        $service = new UserService('10 day');
        // updated 11 days ago — past the 10 day window
        $user = $this->userUpdatedAt(new \DateTime('-11 day'));

        self::assertFalse($service->isActive($user));
    }

    public function testUserUpdatedNowIsActive(): void
    {
        $service = new UserService('10 day');
        $user = $this->userUpdatedAt(new \DateTime());

        self::assertTrue($service->isActive($user));
    }

    public function testEmptyStalePeriodMakesEveryoneActive(): void
    {
        $service = new UserService('');
        // even a very old user is active when no stalePeriod is configured
        $user = $this->userUpdatedAt(new \DateTime('-10 year'));

        self::assertTrue($service->isActive($user));
        self::assertNull($service->getStaleDateTime());
    }

    public function testStaleDateTimeReflectsConfiguredPeriod(): void
    {
        $service = new UserService('10 day');

        $staleDateTime = $service->getStaleDateTime();
        self::assertInstanceOf(\DateTime::class, $staleDateTime);

        // roughly 10 days ago (allow a small window for clock drift during the test)
        $expected = new \DateTime()->sub(\DateInterval::createFromDateString('10 day'));
        self::assertEqualsWithDelta($expected->getTimestamp(), $staleDateTime->getTimestamp(), 5);
    }

    public function testUserWithNullUpdatedIsInactiveWhenStalePeriodSet(): void
    {
        // documents actual behavior: a never-updated user (updated === null) is
        // treated as inactive once a stalePeriod exists
        $service = new UserService('10 day');
        $user = new User();
        $user->setName('never-updated');

        self::assertFalse($service->isActive($user));
    }
}
