<?php

namespace App\Tests\Controller;

use App\Service\SettingsService;
use App\Tests\Controller\Api\AbstractApplicationTestCase;

class OptionalSettingsTest extends AbstractApplicationTestCase
{
    /**
     * @param callable(array<string, mixed>): array<string, mixed> $change
     */
    private function changeSettings(callable $change): void
    {
        $settings = static::getContainer()->getParameter('strichliste');
        static::getContainer()->set(SettingsService::class, new SettingsService($change($settings)));
        // a reboot between requests would drop the override
        $this->client->disableReboot();
    }

    public function testEverybodyIsActiveWithoutStalePeriod(): void
    {
        $this->changeSettings(static function (array $settings) {
            unset($settings['user']['stalePeriod']);

            return $settings;
        });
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
        $this->changeSettings(static function (array $settings) {
            $settings['article']['enabled'] = false;
            $settings['payment']['transactions']['enabled'] = false;

            return $settings;
        });
        $userId = $this->createUserDb('Alice');

        foreach (['buy', 'transfer'] as $action) {
            $this->client->request('POST', "/user/$userId/transactions/$action");
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testWithoutCustomAmountsOnlyPresetsAreAccepted(): void
    {
        $this->changeSettings(static function (array $settings) {
            $settings['payment']['deposit'] = ['enabled' => true, 'custom' => false, 'steps' => [50, 100]];
            $settings['payment']['dispense'] = ['enabled' => false, 'custom' => false, 'steps' => [50]];

            return $settings;
        });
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
