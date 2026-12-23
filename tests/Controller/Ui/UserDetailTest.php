<?php

namespace App\Tests\Controller\Ui;

use App\Entity\Article;
use App\Entity\Transaction;
use App\Entity\User;
use App\Service\SettingsService;
use App\Tests\Controller\Api\AbstractApplicationTestCase;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;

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

    public function testThisIsMeOpensTheUserFirst(): void
    {
        $id = $this->createUserDb('Me');
        $this->client->request('GET', '/');
        $this->assertResponseRedirects('/user/active');

        $crawler = $this->client->request('GET', "/user/$id/edit");
        $this->client->submit($crawler->filter('.me-form button')->form());
        $this->assertResponseRedirects("/user/$id");
        $this->client->followRedirect();
        $this->assertSelectorExists('h1 .me-star');
        $this->client->request('GET', '/');
        $this->assertResponseRedirects("/user/$id");

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->find(User::class, $id)->setDisabled(true);
        $em->flush();
        $this->client->request('GET', '/');
        $this->assertResponseRedirects('/user/active');

        $crawler = $this->client->request('GET', "/user/$id/edit");
        $this->client->submit($crawler->filter('.me-form button')->form());
        $this->assertBrowserNotHasCookie('me');
    }

    public function testThisIsMeNeedsAToken(): void
    {
        $this->client->request('POST', '/user/'.$this->createUserDb('Me').'/me', ['me' => 1]);
        $this->assertBrowserNotHasCookie('me');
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

    public function testFavoritesAreTheMostBoughtActiveArticles(): void
    {
        $userId = $this->createUserDb('Fan');
        $otherId = $this->createUserDb('Other');
        $em = static::getContainer()->get(EntityManagerInterface::class);
        // name => [purchases, active, deleted, buyer]
        foreach ([
            'Once' => [1, true, false, $userId],
            'Twice' => [2, true, false, $userId],
            'Thrice' => [3, true, false, $userId],
            'Another' => [1, true, false, $userId],
            'Archived' => [5, false, false, $userId],
            'Undone' => [5, true, true, $userId],
            'Foreign' => [5, true, false, $otherId],
        ] as $name => [$count, $active, $deleted, $buyer]) {
            $article = $em->find(Article::class, $this->createArticleDb($name, 100))->setActive($active);
            for ($i = 0; $i < $count; ++$i) {
                $em->persist(new Transaction()->setUser($em->find(User::class, $buyer))->setArticle($article)->setAmount(-100)->setDeleted($deleted));
            }
        }
        $em->flush();

        $crawler = $this->client->request('GET', "/user/$userId");
        self::assertSame(['Thrice', 'Twice', 'Another'], $crawler->filter('.favorites__btn')->each(static fn ($node) => $node->text()));

        $this->client->submit($crawler->filter('.favorites form')->form(), [], ['HTTP_ACCEPT' => 'text/vnd.turbo-stream.html, text/html']);
        self::assertResponseRedirects("/user/$userId?tab=cash");
        $this->assertUserBalance($userId, -100);
    }

    #[TestWith([1, 1])]
    #[TestWith([0, 0])]
    #[TestWith([false, 0])]
    public function testNumberOfFavoritesIsConfigurable(int|bool $setting, int $expected): void
    {
        $settings = static::getContainer()->getParameter('strichliste');
        $settings['article']['favorites'] = $setting;
        static::getContainer()->set(SettingsService::class, new SettingsService($settings));
        $this->client->disableReboot();
        $userId = $this->createUserDb('Fan');

        $this->client->request('GET', "/user/$userId");
        self::assertSelectorNotExists('.favorites'); // nothing bought yet

        $em = static::getContainer()->get(EntityManagerInterface::class);
        foreach (['Cola', 'Water'] as $name) {
            $article = $em->find(Article::class, $this->createArticleDb($name, 100));
            $em->persist(new Transaction()->setUser($em->find(User::class, $userId))->setArticle($article)->setAmount(-100));
        }
        $em->flush();

        $this->client->request('GET', "/user/$userId");
        self::assertSelectorCount($expected, '.favorites form');
    }

    public function testBuyTabSortsByOwnPurchasesThenAllPurchasesThenName(): void
    {
        $userId = $this->createUserDb('Buyer');
        $otherId = $this->createUserDb('Other');
        $em = static::getContainer()->get(EntityManagerInterface::class);
        // name => [purchases by everyone, own, own but undone, by someone else]
        foreach ([
            'Beta' => [0, 0, 0, 0],
            'Alpha' => [0, 0, 0, 0],
            'Undone' => [1, 0, 4, 0],
            'Popular' => [9, 0, 0, 9],
            'Mine B' => [1, 1, 0, 0],
            'Mine A' => [1, 1, 0, 0],
            'Mine popular' => [5, 1, 0, 4],
            'Favorite' => [2, 2, 0, 0],
        ] as $name => [$usage, $own, $undone, $foreign]) {
            $article = $em->find(Article::class, $this->createArticleDb($name, 100))->setUsageCount($usage);
            foreach ([[$own, $userId, false], [$undone, $userId, true], [$foreign, $otherId, false]] as [$count, $buyer, $deleted]) {
                for ($i = 0; $i < $count; ++$i) {
                    $em->persist(new Transaction()->setUser($em->find(User::class, $buyer))->setArticle($article)->setAmount(-100)->setDeleted($deleted));
                }
            }
        }
        $em->flush();

        $html = $this->client->request('GET', "/user/$userId?tab=buy")->filter('.buy-tab')->html();
        $names = ['Favorite', 'Mine popular', 'Mine A', 'Mine B', 'Popular', 'Undone', 'Alpha', 'Beta'];
        $positions = array_map(static fn (string $name) => strpos($html, ">$name<"), $names);
        self::assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        self::assertSame($sorted, $positions);
    }

    #[TestWith([1, 2])]
    #[TestWith([0, 0])]
    #[TestWith([false, 0])]
    public function testBuyTabHidesArticlesAfterTheConfiguredNumber(int|bool $setting, int $hidden): void
    {
        $settings = static::getContainer()->getParameter('strichliste');
        $settings['article']['perPage'] = $setting;
        static::getContainer()->set(SettingsService::class, new SettingsService($settings));
        foreach (['Cola', 'Mate', 'Water'] as $name) {
            $this->createArticleDb($name, 100);
        }

        $this->client->request('GET', '/user/'.$this->createUserDb('Buyer').'?tab=buy');
        self::assertSelectorCount(3, '.buy-tab__tile-form');
        self::assertSelectorCount($hidden, '.buy-tab__tile-form[hidden]');
        self::assertSelectorCount($hidden ? 1 : 0, '.buy-tab__more');
    }
}
