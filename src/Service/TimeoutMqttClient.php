<?php

namespace App\Service;

use PhpMqtt\Client\Exceptions\DataTransferException;
use PhpMqtt\Client\MqttClient;

/**
 * php-mqtt/client ignores its timeouts while it waits for the broker's first answer.
 * A silent broker would keep every worker busy until strichliste stops responding.
 */
class TimeoutMqttClient extends MqttClient
{
    private const int TIMEOUT = 3; // seconds

    protected function readFromSocket(int $limit = self::SOCKET_READ_BUFFER_SIZE, bool $withoutBlocking = false): string
    {
        $data = parent::readFromSocket($limit, true);
        $deadline = microtime(true) + self::TIMEOUT;
        while (!$withoutBlocking && strlen($data) < $limit) {
            if (microtime(true) > $deadline) {
                throw new DataTransferException(DataTransferException::EXCEPTION_RX_DATA, 'No answer from the broker.');
            }
            usleep(1000);
            $data .= parent::readFromSocket($limit - strlen($data), true);
        }

        return $data;
    }
}
