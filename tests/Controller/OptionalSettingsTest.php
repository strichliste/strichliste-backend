<?php

namespace App\Tests\Controller;

use App\Tests\Controller\Api\AbstractApplicationTestCase;

class OptionalSettingsTest extends AbstractApplicationTestCase
{
    public function testEverybodyIsActiveWithoutStalePeriod(): void
    {
        $this->setEnv(['STRICHLISTE_USER_STALE_PERIOD' => '']);
        $this->createUserDb('Alice');

        self::assertCount(1, $this->requestJson('GET', '/api/user?active=true')['users']);
        self::assertCount(0, $this->requestJson('GET', '/api/user?active=false')['users']);
        $this->client->request('GET', '/user/active');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '.user-card');
        $this->client->request('GET', '/user/inactive');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(0, '.user-card');
    }

    public function testDisabledFeaturesRejectDirectPosts(): void
    {
        $this->setEnv(['STRICHLISTE_ARTICLE_ENABLED' => 'false', 'STRICHLISTE_PAYMENT_TRANSACTIONS_ENABLED' => 'false']);
        $userId = $this->createUserDb('Alice');

        foreach (['buy', 'transfer'] as $action) {
            $this->client->request('POST', "/user/$userId/transactions/$action");
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testWithoutCustomAmountsOnlyPresetsAreAccepted(): void
    {
        $this->setEnv([
            'STRICHLISTE_PAYMENT_DEPOSIT_CUSTOM' => 'false',
            'STRICHLISTE_PAYMENT_DEPOSIT_STEPS' => '[50,100]',
            'STRICHLISTE_PAYMENT_DISPENSE_ENABLED' => 'false',
            'STRICHLISTE_PAYMENT_DISPENSE_CUSTOM' => 'false',
            'STRICHLISTE_PAYMENT_DISPENSE_STEPS' => '[50]',
        ]);
        $userId = $this->createUserDb('Alice');
        $form = $this->client->request('GET', "/user/$userId")->filter('.step-form')->form();

        $this->client->submit($form);
        $this->assertUserBalance($userId, 50);

        $values = $form->getPhpValues();
        $name = array_key_first($values);
        foreach ([['amount' => '1.23'], ['direction' => 'dispense']] as $change) {
            $this->client->request('POST', $form->getUri(), [$name => $change + $values[$name]]);
            self::assertResponseStatusCodeSame(404);
        }
        $this->assertUserBalance($userId, 50);
    }
}
