<?php

namespace App\EventSubscriber;

use App\Entity\Transaction;
use App\Entity\User;
use App\Serializer\TransactionSerializer;
use App\Serializer\UserSerializer;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\Exceptions\DataTransferException;
use PhpMqtt\Client\MqttClient;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\SerializerInterface;

class MqttSubscriber implements EventSubscriberInterface
{
    /** @var list<array{string, string}> topic and payload */
    private array $messages = [];

    // The MQTT_* values are not in strichliste.yaml: /api/settings would show the password to everyone.
    public function __construct(
        private readonly TransactionSerializer $transactionSerializer,
        private readonly UserSerializer $userSerializer,
        private readonly SerializerInterface $serializer,
        private readonly LoggerInterface $logger,
        #[Autowire(env: 'MQTT_HOST')] private readonly string $host,
        #[Autowire(env: 'int:MQTT_PORT')] private readonly int $port,
        #[Autowire(env: 'bool:MQTT_TLS')] private readonly bool $tls,
        #[Autowire(env: 'MQTT_USERNAME')] private readonly string $username,
        #[Autowire(env: 'MQTT_PASSWORD')] #[\SensitiveParameter] private readonly string $password,
        #[Autowire(env: 'MQTT_BASE_TOPIC')] private readonly string $baseTopic,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'user.created' => 'queue',
            'transaction.created' => 'queue',
            'transaction.reverted' => 'queue',
            // after the response is sent, so a slow broker never delays a booking
            KernelEvents::TERMINATE => 'publish',
            ConsoleEvents::TERMINATE => 'publish',
        ];
    }

    public function queue(User|Transaction $entity, string $event): void
    {
        if ('' === $this->host) {
            return;
        }

        $data = $entity instanceof User ? $this->userSerializer->serialize($entity) : $this->transactionSerializer->serialize($entity);
        $this->messages[] = [
            trim($this->baseTopic, '/').'/'.str_replace('.', '/', $event),
            $this->serializer->serialize($data, 'json', [
                AbstractNormalizer::IGNORED_ATTRIBUTES => ['email'],
            ]),
        ];
    }

    // ponytail: sent once, so events are lost while the broker is down. Needs a queue table if that matters.
    public function publish(): void
    {
        $messages = $this->messages;
        $this->messages = [];
        if (!$messages) {
            return;
        }

        try {
            $this->send($messages);
        } catch (\Throwable $e) {
            $this->logger->error('MQTT: {count} event(s) lost: {error}', ['count' => count($messages), 'error' => $e->getMessage()]);
        }
    }

    /**
     * @param list<array{string, string}> $messages
     */
    private function send(array $messages): void
    {
        $client = new class($this->host, $this->port) extends MqttClient {
            // the library waits forever if the broker accepts the connection but never answers
            protected function readFromSocket(int $limit = self::SOCKET_READ_BUFFER_SIZE, bool $withoutBlocking = false): string
            {
                $data = parent::readFromSocket($limit, true);
                $deadline = microtime(true) + 3;
                while (!$withoutBlocking && strlen($data) < $limit) {
                    if (microtime(true) > $deadline) {
                        throw new DataTransferException(DataTransferException::EXCEPTION_RX_DATA, 'No answer from the broker.');
                    }
                    usleep(1000);
                    $data .= parent::readFromSocket($limit - strlen($data), true);
                }

                return $data;
            }
        };
        $client->connect(new ConnectionSettings()
            ->setUsername($this->username ?: null)
            ->setPassword($this->password ?: null)
            ->setUseTls($this->tls)
            ->setConnectTimeout(3)
            ->setSocketTimeout(3), true);
        foreach ($messages as [$topic, $payload]) {
            $client->publish($topic, $payload);
        }
        $client->disconnect();
    }
}
