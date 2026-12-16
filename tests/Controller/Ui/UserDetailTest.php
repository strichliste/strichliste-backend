<?php

namespace App\Tests\Controller\Ui;

use App\Service\SettingsService;
use App\Tests\Controller\Api\AbstractApplicationTestCase;

class UserDetailTest extends AbstractApplicationTestCase
{
    public function testDisabledTransactionsKeepDepositAndDispense(): void
    {
        $settings = static::getContainer()->getParameter('strichliste');
        $settings['payment']['transactions']['enabled'] = false;
        static::getContainer()->set(SettingsService::class, new SettingsService($settings));

        $crawler = $this->client->request('GET', '/user/'.$this->createUserDb('NoSend'));

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('.step-card'));
        $this->assertCount(0, $crawler->filter('a[href*="tab=send"]'));
    }
}
