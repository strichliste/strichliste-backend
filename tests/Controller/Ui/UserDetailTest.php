<?php

namespace App\Tests\Controller\Ui;

use App\Entity\Transaction;
use App\Entity\User;
use App\Service\SettingsService;
use App\Tests\Controller\Api\AbstractApplicationTestCase;
use Doctrine\ORM\EntityManagerInterface;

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
        $this->assertCount(1, $crawler->filter('.buy-tab'));
        $this->assertCount(0, $crawler->filter('.step-card'));

        // the kernel reboots between requests and would drop the settings override
        $this->client->disableReboot();
        $crawler = $this->client->click($crawler->filter('.user-tabs a[href*="tab=cash"]')->link());
        $this->assertCount(1, $crawler->filter('.step-card'));
    }

    public function testKioskLabelsAndAmountsRespectGermanLocale(): void
    {
        $settings = static::getContainer()->getParameter('strichliste');
        $settings['i18n']['language'] = 'de';
        static::getContainer()->set(SettingsService::class, new SettingsService($settings));
        $this->createArticleDb('Sprudel', 125);
        $this->client->request('GET', '/user/'.$this->createUserDb('Käufer').'?tab=buy');
        $this->assertSelectorTextContains('.done', 'Fertig');
        $this->assertSelectorTextContains('.user-tabs', 'Bargeld');
        $this->assertSelectorTextContains('.buy-tab__tile', '€1,25');
    }

    public function testTimesAreShownInTheConfiguredTimezone(): void
    {
        $settings = static::getContainer()->getParameter('strichliste');
        $settings['i18n']['timezone'] = 'Pacific/Kiritimati'; // UTC+14, no DST
        static::getContainer()->set(SettingsService::class, new SettingsService($settings));

        $userId = $this->createUserDb('Timezone');
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $now = new \DateTime();
        foreach ([$now, new \DateTime('2026-01-01 12:00:00 UTC')] as $created) {
            $created->setTimezone(new \DateTimeZone(date_default_timezone_get()));
            $tx = new Transaction()->setUser($em->find(User::class, $userId))->setAmount(100)->setCreated($created);
            $em->persist($tx);
        }
        $em->flush();

        $crawler = $this->client->request('GET', '/user/'.$userId);
        $text = $crawler->filter('.transaction-list')->text();
        $local = (clone $now)->setTimezone(new \DateTimeZone('Pacific/Kiritimati'));
        $this->assertStringContainsString('Today '.$local->format('H:i'), $text);
        $this->assertStringContainsString('2026-01-02 02:00:00', $text);
    }
}
