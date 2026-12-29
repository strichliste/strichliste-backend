<?php

namespace App\Tests\Controller\Ui;

use App\Entity\User;
use App\Service\SettingsService;
use App\Tests\Controller\Api\AbstractApplicationTestCase;
use Doctrine\ORM\EntityManagerInterface;

class KioskTest extends AbstractApplicationTestCase
{
    public function testSearchEnginesStayOut(): void
    {
        $this->client->request('GET', '/user/active');
        self::assertSelectorExists('meta[name="robots"][content="noindex, nofollow"]');

        $this->client->request('GET', '/api/user');
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');
    }

    public function testCashNeedsAnExplicitDirectionAndAPositiveAmount(): void
    {
        $id = $this->createUserDb('Cash');
        foreach ([['amount' => '2.50'], ['direction' => 'deposit', 'amount' => '-2.50'], ['direction' => 'dispense', 'amount' => '-2.50']] as $fields) {
            $page = $this->client->request('GET', "/user/$id?tab=cash");
            $fields['_token'] = $page->filter('.custom-form input[name="create_transaction[_token]"]')->attr('value');
            $this->client->request('POST', "/user/$id/transactions/create", ['create_transaction' => $fields]);
            $this->assertResponseRedirects("/user/$id?tab=cash", 303);
            $result = $this->client->followRedirect();
            $this->assertCount(1, $result->filter('.flash--error'));
            $this->assertCount(0, $result->filter('.transaction-row'));
        }
        $this->assertUserBalance($id, 0);
    }

    public function testCashPresetsExplainAccountAndTransactionLimits(): void
    {
        $settings = static::getContainer()->getParameter('strichliste');
        $settings['account']['boundary'] = ['upper' => 375, 'lower' => false];
        $settings['payment']['boundary'] = ['upper' => false, 'lower' => -150];
        static::getContainer()->set(SettingsService::class, new SettingsService($settings));

        $this->client->request('GET', '/user/'.$this->createUserDb('Cash limits').'?tab=cash');
        $this->assertSelectorCount(2, '.step-btn--green:disabled');
        $this->assertSelectorCount(3, '.step-btn--red:disabled');
        $this->assertSelectorTextContains('#deposit-disabled-help', '€3.75');
        $this->assertSelectorTextContains('#dispense-disabled-help', '€1.50');
        $this->assertSelectorCount(0, '.transaction-row');
    }

    public function testSplitRejectsDuplicatesAndCanPreviewWithoutBooking(): void
    {
        $payer = $this->createUserDb('Payer');
        $first = $this->createUserDb('First');
        $last = $this->createUserDb('Last');
        $page = $this->client->request('GET', '/split-invoice');
        $data = [
            '_token' => $page->filter('input[name="_token"]')->attr('value'),
            'recipient' => $payer, 'amount' => '27,50',
            'participants' => [$first, $last, $first],
        ];
        $result = $this->client->request('POST', '/split-invoice', $data);
        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString('already included', $result->filter('.row-error')->text());

        $data['participants'] = [$first, '', $payer, $last];
        $preview = $this->client->request('POST', '/split-invoice?preview=1', $data);
        $this->assertResponseIsSuccessful();
        $this->assertSame(['€9.17', '', '€9.17', '€9.16'], $preview->filter('.split-invoice-participants-list .participants__share')->each(static fn ($share) => $share->text()));
        $this->assertStringContainsString('€18.33', $preview->filter('#split-preview')->text());
        $this->assertUserBalance($payer, 0);
        $this->assertUserBalance($first, 0);
        $this->assertUserBalance($last, 0);
    }

    public function testSearchIncludesInactiveButNotDisabledUsersAndEscapesWildcards(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->createUserDb('MatchAny');
        $this->createUserDb('Match_Active');
        $this->createUserDb('Match_Inactive');
        $this->createUserDb('Match_Disabled');
        $em->createQuery('UPDATE '.User::class.' u SET u.updated = NULL WHERE u.name = :name')
            ->setParameter('name', 'Match_Inactive')->execute();
        $em->createQuery('UPDATE '.User::class.' u SET u.disabled = true WHERE u.name = :name')
            ->setParameter('name', 'Match_Disabled')->execute();
        $em->clear();
        $this->client->request('GET', '/user/active');
        $this->assertSelectorTextNotContains('.user-grid', 'Match_Inactive');
        $this->client->request('GET', '/user/active?q=match_');
        $this->assertSelectorCount(2, '.user-card');
        $this->assertSelectorTextContains('.user-grid', 'Match_Inactive');
        $this->assertSelectorTextContains('.user-grid', 'Match_Active');
    }

    public function testPurchaseWithoutJavascriptStaysOnBuyEvenIfCashIsDefault(): void
    {
        $settings = static::getContainer()->getParameter('strichliste');
        $settings['article']['autoOpen'] = false;
        static::getContainer()->set(SettingsService::class, new SettingsService($settings));
        $this->client->disableReboot();
        $id = $this->createUserDb('Buyer');
        $this->createArticleDb('Coffee', 50);
        $page = $this->client->request('GET', "/user/$id?tab=buy");
        $this->client->submit($page->filter('.buy-tab__tile-form')->form());
        $this->assertResponseRedirects("/user/$id?tab=buy", 303);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.user-receipt', 'Coffee');
        $this->assertSelectorTextContains('.user-receipt', '-€0.50');
        $this->assertSelectorCount(1, '.receipt-undo');
        $this->assertSelectorCount(1, '.buy-tab');
    }

    public function testTransactionRowsShowTheQuantityOfMultiItemPurchases(): void
    {
        $id = $this->createUserDb('Buyer');
        $articleId = $this->createArticleDb('Club-Mate', 150);
        foreach ([3, 1] as $quantity) {
            $this->client->request('POST', "/api/user/$id/transaction", ['articleId' => $articleId, 'quantity' => $quantity]);
            $this->assertResponseIsSuccessful();
        }

        foreach (["/user/$id", "/user/$id/transactions"] as $url) {
            $badges = $this->client->request('GET', $url)->filter('.transaction-row .article-badge')->each(static fn ($badge) => $badge->text());
            $this->assertEqualsCanonicalizing(['3 × Club-Mate', 'Club-Mate'], $badges, $url);
        }
    }
}
