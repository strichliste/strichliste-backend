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

    public function testDepositStaysReachableWithAutoOpen(): void
    {
        $settings = static::getContainer()->getParameter('strichliste');
        $settings['article']['autoOpen'] = true;
        static::getContainer()->set(SettingsService::class, new SettingsService($settings));

        $crawler = $this->client->request('GET', '/user/'.$this->createUserDb('AutoOpen'));
        $this->assertCount(0, $crawler->filter('.step-card'));

        // the kernel reboots between requests and would drop the settings override
        $this->client->disableReboot();
        $crawler = $this->client->click($crawler->filter('.user-tabs a[aria-current]')->link());
        $this->assertCount(1, $crawler->filter('.step-card'));
    }
}
