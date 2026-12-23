<?php

namespace App\Tests\EventSubscriber;

use App\Entity\User;
use App\Tests\Controller\Api\AbstractApplicationTestCase;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;

class MqttSubscriberTest extends AbstractApplicationTestCase
{
    // accepts one connection and prints everything it receives
    private const string BROKER = <<<'PHP'
        $server = stream_socket_server('tcp://127.0.0.1:0');
        echo parse_url('tcp://'.stream_socket_get_name($server, false), PHP_URL_PORT), "\n";
        $client = stream_socket_accept($server, 10);
        stream_set_timeout($client, 5);
        echo fread($client, 8192);
        fwrite($client, "\x20\x02\x00\x00"); // CONNACK
        echo stream_get_contents($client);
        PHP;

    protected function tearDown(): void
    {
        unset($_ENV['MQTT_HOST'], $_ENV['MQTT_PORT'], $_ENV['MQTT_USERNAME'], $_ENV['MQTT_PASSWORD'], $_ENV['MQTT_BASE_TOPIC']);
        parent::tearDown();
    }

    #[TestWith(['book', 'transaction/created{"id":%d,"user":{"id":%d,"name":"Mia","balance":250,'])]
    #[TestWith(['addUserInTheApi', 'user/created{"id":%d,"name":"Mia","balance":0,'])]
    #[TestWith(['addUserInTheUi', 'user/created{"id":%d,"name":"Mia","balance":0,'])]
    public function testEventsArePublished(string $action, string $expected): void
    {
        $broker = proc_open([\PHP_BINARY, '-r', self::BROKER], [1 => ['pipe', 'w']], $pipes);
        $_ENV['MQTT_HOST'] = '127.0.0.1';
        $_ENV['MQTT_PORT'] = trim((string) fgets($pipes[1]));
        $_ENV['MQTT_USERNAME'] = 'kiosk';
        $_ENV['MQTT_PASSWORD'] = 'secret';
        $_ENV['MQTT_BASE_TOPIC'] = 'home/bar/';

        $this->$action();

        $received = (string) stream_get_contents($pipes[1]);
        proc_close($broker);
        self::assertStringContainsString('kiosk', $received);
        self::assertStringContainsString('secret', $received);
        self::assertStringMatchesFormat("%ahome/bar/$expected%a", $received);
        self::assertStringNotContainsString('mia@example.com', $received);
    }

    public function testABrokerThatNeverAnswersIsGivenUp(): void
    {
        $silent = stream_socket_server('tcp://127.0.0.1:0');
        $_ENV['MQTT_HOST'] = '127.0.0.1';
        $_ENV['MQTT_PORT'] = (string) parse_url('tcp://'.stream_socket_get_name($silent, false), PHP_URL_PORT);

        $start = microtime(true);
        $this->book();
        self::assertLessThan(6, microtime(true) - $start);
    }

    public function testABookingWorksWithoutTheBroker(): void
    {
        $_ENV['MQTT_HOST'] = '127.0.0.1';
        $_ENV['MQTT_PORT'] = '1';

        $this->book();
    }

    private function addUserInTheApi(): void
    {
        $this->client->jsonRequest('POST', '/api/user', ['name' => 'Mia', 'email' => 'mia@example.com']);
        self::assertResponseIsSuccessful();
    }

    private function addUserInTheUi(): void
    {
        $form = $this->client->request('GET', '/user/active/add')->filter('main form')->form();
        $this->client->submit($form, ['create_user[name]' => 'Mia']);
        self::assertResponseStatusCodeSame(303);
    }

    private function book(): void
    {
        $id = $this->createUserDb('Mia');
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->find(User::class, $id)->setEmail('mia@example.com');
        $em->flush();

        $this->client->jsonRequest('POST', "/api/user/$id/transaction", ['amount' => 250]);
        self::assertResponseIsSuccessful();
    }
}
