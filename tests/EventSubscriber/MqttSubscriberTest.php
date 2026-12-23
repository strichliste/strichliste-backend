<?php

namespace App\Tests\EventSubscriber;

use App\Entity\User;
use App\Serializer\TransactionSerializer;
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

    protected function setUp(): void
    {
        parent::setUp();
        $_ENV['MQTT_TLS'] = 'false';
        $_ENV['MQTT_USERNAME'] = $_ENV['MQTT_PASSWORD'] = '';
    }

    protected function tearDown(): void
    {
        unset($_ENV['MQTT_HOST'], $_ENV['MQTT_PORT'], $_ENV['MQTT_TLS'], $_ENV['MQTT_USERNAME'], $_ENV['MQTT_PASSWORD'], $_ENV['MQTT_BASE_TOPIC']);
        parent::tearDown();
    }

    #[TestWith(['book', 'transaction/created{"id":%d,"user":{"id":%d,"name":"Mia","balance":250,'])]
    #[TestWith(['addUserInTheApi', 'user/created{"id":%d,"name":"Mia","balance":0,'])]
    #[TestWith(['addUserInTheUi', 'user/created{"id":%d,"name":"Mia","balance":0,'])]
    #[TestWith(['book', 'transaction/created{"id":%d,"user":{"id":%d,"name":"Mia","balance":250,', '0', '0'])]
    public function testEventsArePublished(string $action, string $expected, string $username = 'kiosk', string $password = 'secret'): void
    {
        $broker = proc_open([\PHP_BINARY, '-r', self::BROKER], [1 => ['pipe', 'w']], $pipes);
        $_ENV['MQTT_HOST'] = '127.0.0.1';
        $_ENV['MQTT_PORT'] = trim((string) fgets($pipes[1]));
        $_ENV['MQTT_USERNAME'] = $username;
        $_ENV['MQTT_PASSWORD'] = $password;
        $_ENV['MQTT_BASE_TOPIC'] = 'home/bar/';

        $this->$action();

        $received = (string) stream_get_contents($pipes[1]);
        proc_close($broker);
        // CONNECT ends with the two length-prefixed credentials.
        self::assertStringContainsString(pack('n', strlen($username)).$username.pack('n', strlen($password)).$password, $received);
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

    #[TestWith(['', ''])]
    #[TestWith(['127.0.0.1', 'invalid'])]
    #[TestWith(['127.0.0.1', '1'])]
    public function testABookingWorksWithoutTheBroker(string $host, string $port): void
    {
        $_ENV['MQTT_HOST'] = $host;
        $_ENV['MQTT_PORT'] = $port;

        $this->book();
    }

    public function testSplitSucceedsEvenWhenEventSerializationFails(): void
    {
        $_ENV['MQTT_HOST'] = '127.0.0.1';
        $this->client->disableReboot();
        $serializer = $this->createMock(TransactionSerializer::class);
        $serializer->expects(self::exactly(2))->method('serialize')->willThrowException(new \RuntimeException('Cannot serialize event'));
        static::getContainer()->set(TransactionSerializer::class, $serializer);

        $payer = $this->createUserDb('Payer');
        $alice = $this->createUserDb('Alice');
        $bob = $this->createUserDb('Bob');
        $page = $this->client->request('GET', '/split-invoice');
        $this->client->request('POST', '/split-invoice', [
            '_token' => $page->filter('input[name="_token"]')->attr('value'),
            'recipient' => $payer, 'amount' => '2,00', 'participants' => [$alice, $bob],
        ]);

        self::assertResponseRedirects("/user/$payer", 303);
        $this->assertUserBalance($payer, 200);
        $this->assertUserBalance($alice, -100);
        $this->assertUserBalance($bob, -100);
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
