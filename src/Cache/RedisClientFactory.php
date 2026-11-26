<?php

declare(strict_types=1);

namespace Nexis\Cache;

use Nexis\Kernel\Config;

final class RedisClientFactory
{
    /**
     * Returns null when neither ext-redis nor Predis is installed.
     * Throws \RuntimeException when a client exists but the connection fails.
     */
    public static function create(Config $config): ?RedisClient
    {
        $host = (string) $config->get('redis.host', '127.0.0.1');
        $port = (int) $config->get('redis.port', 6379);
        $password = (string) $config->get('redis.password', '');
        $db = (int) $config->get('redis.db', 0);

        try {
            if (class_exists(\Redis::class)) {
                $redis = new \Redis();
                $redis->connect($host, $port, 2.0);
                if ($password !== '') {
                    $redis->auth($password);
                }
                if ($db !== 0) {
                    $redis->select($db);
                }

                return new ExtRedisClient($redis);
            }

            if (class_exists(\Predis\Client::class)) {
                $params = ['scheme' => 'tcp', 'host' => $host, 'port' => $port, 'database' => $db, 'timeout' => 2.0];
                if ($password !== '') {
                    $params['password'] = $password;
                }
                $client = new \Predis\Client($params);
                $client->connect();

                return new PredisRedisClient($client);
            }
        } catch (\Throwable $e) {
            throw new \RuntimeException('Redis connection failed: ' . $e->getMessage(), 0, $e);
        }

        return null;
    }
}
