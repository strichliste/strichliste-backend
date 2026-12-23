<?php

namespace App\EventSubscriber;

use App\Entity\Transaction;
use App\Serializer\TransactionSerializer;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\SerializerInterface;

class MqttSubscriber implements EventSubscriberInterface
{
    private const int TIMEOUT = 3; // seconds

    /** @var list<array{string, string}> topic and payload */
    private array $messages = [];

    // The MQTT_* values are not in strichliste.yaml: /api/settings would show the password to everyone.
    public function __construct(
        private readonly TransactionSerializer $transactionSerializer,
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
            'transaction.created' => 'queue',
            'transaction.reverted' => 'queue',
            // after the response is sent, so a slow broker never delays a booking
            KernelEvents::TERMINATE => 'publish',
            ConsoleEvents::TERMINATE => 'publish',
        ];
    }

    public function queue(Transaction $transaction, string $event): void
    {
        if ('' === $this->host) {
            return;
        }

        $this->messages[] = [
            trim($this->baseTopic, '/').'/'.str_replace('.', '/', $event),
            $this->serializer->serialize($this->transactionSerializer->serialize($transaction), 'json', [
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
     * MQTT 3.1.1: log in, publish with QoS 0, disconnect.
     *
     * @param list<array{string, string}> $messages
     */
    private function send(array $messages): void
    {
        $address = ($this->tls ? 'tls' : 'tcp')."://$this->host:$this->port";
        $socket = @stream_socket_client($address, $code, $error, self::TIMEOUT);
        if (!$socket) {
            throw new \RuntimeException("cannot connect to $address: ".($error ?: 'TLS failed, is the certificate valid?'));
        }
        stream_set_timeout($socket, self::TIMEOUT);

        $login = '' === $this->username ? '' : $this->string($this->username).$this->string($this->password);
        fwrite($socket, $this->packet(0x10, $this->string('MQTT')
            ."\x04" // protocol version 3.1.1
            .('' === $login ? "\x02" : "\xC2") // clean session, with or without user and password
            .pack('n', 60) // keep-alive in seconds
            .$this->string('strichliste-'.bin2hex(random_bytes(4)))
            .$login));

        $answer = (string) stream_get_contents($socket, 4);
        if ("\x20\x02\x00\x00" !== $answer) {
            throw new \RuntimeException(4 === strlen($answer) ? 'the broker refused the login, code '.ord($answer[3]) : 'no answer from the broker');
        }

        foreach ($messages as [$topic, $payload]) {
            fwrite($socket, $this->packet(0x30, $this->string($topic).$payload));
        }
        fwrite($socket, $this->packet(0xE0, ''));
        fclose($socket);
    }

    private function packet(int $type, string $body): string
    {
        $length = '';
        $rest = strlen($body);
        do {
            $byte = $rest % 128;
            $rest = intdiv($rest, 128);
            $length .= chr($rest > 0 ? $byte | 128 : $byte);
        } while ($rest > 0);

        return chr($type).$length.$body;
    }

    private function string(string $value): string
    {
        return pack('n', strlen($value)).$value;
    }
}
