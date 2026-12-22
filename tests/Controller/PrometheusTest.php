<?php

namespace App\Tests\Controller;

use App\Entity\Article;
use App\Entity\Transaction;
use App\Entity\User;
use App\Service\SettingsService;
use App\Service\TransactionService;
use App\Tests\Controller\Api\AbstractApplicationTestCase;
use Doctrine\ORM\EntityManagerInterface;

class PrometheusTest extends AbstractApplicationTestCase
{
    public function testIsOffByDefaultAndLeadsToTheStatistics(): void
    {
        $this->client->request('GET', '/metrics');
        self::assertResponseRedirects('/statistics');
    }

    public function testMetrics(): void
    {
        $settings = static::getContainer()->getParameter('strichliste');
        $settings['metrics']['prometheus'] = true;
        static::getContainer()->set(SettingsService::class, new SettingsService($settings));

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $alice = $em->find(User::class, $this->createUserDb('Alice'));
        $bob = $em->find(User::class, $this->createUserDb('Bob'));
        $em->find(User::class, $this->createUserDb('Gone'))->setDisabled(true)->setBalance(9999);
        $em->flush();
        $mate = $em->find(Article::class, $this->createArticleDb('Mate "0,5" \\', 150));

        $transactions = static::getContainer()->get(TransactionService::class);
        $transactions->purchaseArticle($bob, $mate);
        $em->persist(new Transaction()->setUser($alice)->setAmount(1000));
        $em->persist(new Transaction()->setUser($alice)->setAmount(-200)->setDeleted(true));
        $incoming = new Transaction()->setUser($bob)->setAmount(300);
        $outgoing = new Transaction()->setUser($alice)->setAmount(-300);
        $em->persist($incoming);
        $em->persist($outgoing);
        $em->flush();
        $incoming->setSenderTransaction($outgoing);
        $outgoing->setRecipientTransaction($incoming);
        $alice->setBalance(700);
        $em->flush();

        $this->client->request('GET', '/metrics');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/plain; version=0.0.4; charset=utf-8');
        $body = (string) $this->client->getResponse()->getContent();

        foreach ([
            'strichliste_users{state="active"} 2',
            'strichliste_users{state="inactive"} 0',
            'strichliste_users{state="disabled"} 1',
            'strichliste_balance_cents{sign="positive"} 700',
            'strichliste_balance_cents{sign="negative"} -150',
            'strichliste_transactions_total{type="deposit"} 1',
            'strichliste_transactions_total{type="withdrawal"} 1',
            'strichliste_transactions_total{type="purchase"} 1',
            'strichliste_transactions_total{type="transfer"} 1',
            'strichliste_transaction_amount_cents_total{type="withdrawal"} 200',
            'strichliste_transaction_amount_cents_total{type="transfer"} 300',
            'strichliste_article_purchases_total{article="Mate \\"0,5\\" \\\\"} 1',
        ] as $line) {
            self::assertStringContainsString($line."\n", $body);
        }
        self::assertStringContainsString('strichliste_info{version="', $body);
        self::assertStringNotContainsString('Alice', $body);
    }
}
