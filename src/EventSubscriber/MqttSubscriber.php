<?php

namespace App\EventSubscriber;

use App\Entity\Transaction;
use App\Entity\User;
use App\Serializer\TransactionSerializer;
use App\Serializer\UserSerializer;
use App\Service\TimeoutMqttClient;
use PhpMqtt\Client\ConnectionSettings;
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

    public function __construct(
        private readonly TransactionSerializer $transactionSerializer,
        private readonly UserSerializer $userSerializer,
        private readonly SerializerInterface $serializer,
        private readonly LoggerInterface $logger,
        #[Autowire(env: 'MQTT_HOST')] private readonly string $host,
        #[Autowire(env: 'MQTT_PORT')] private readonly string $port,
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

        // The write has already committed. A failed event must never prompt a retry.
        try {
            $data = $entity instanceof User ? $this->userSerializer->serialize($entity) : $this->transactionSerializer->serialize($entity);
            $this->messages[] = [
                trim($this->baseTopic, '/').'/'.str_replace('.', '/', $event),
                $this->serializer->serialize($data, 'json', [
                    AbstractNormalizer::IGNORED_ATTRIBUTES => ['email'],
                ]),
            ];
        } catch (\Throwable $e) {
            $this->logger->error('MQTT: could not serialize {event}: {error}', ['event' => $event, 'error' => $e->getMessage()]);
        }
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
        $port = filter_var($this->port, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if (false === $port) {
            throw new \InvalidArgumentException('MQTT_PORT must be an integer between 1 and 65535.');
        }

        $client = new TimeoutMqttClient($this->host, $port);
        $client->connect(new ConnectionSettings()
            ->setUsername('' === $this->username ? null : $this->username)
            ->setPassword('' === $this->password ? null : $this->password)
            ->setUseTls($this->tls)
            ->setConnectTimeout(3)
            ->setSocketTimeout(3), true);
        foreach ($messages as [$topic, $payload]) {
            $client->publish($topic, $payload);
        }
        $client->disconnect();
    }
}
