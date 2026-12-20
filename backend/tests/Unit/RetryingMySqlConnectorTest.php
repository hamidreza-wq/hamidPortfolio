<?php

namespace Tests\Unit;

use App\Database\RetryingMySqlConnector;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

class RetryingMySqlConnectorTest extends TestCase
{
    private function connector(array $failures): RetryingMySqlConnector
    {
        return new class($failures) extends RetryingMySqlConnector
        {
            public int $attempts = 0;

            public array $pauses = [];

            public function __construct(private array $failures) {}

            protected function createPdoConnection($dsn, $username, #[\SensitiveParameter] $password, $options)
            {
                $this->attempts++;
                if ($failure = array_shift($this->failures)) {
                    throw new PDOException($failure);
                }

                return new PDO('sqlite::memory:');
            }

            protected function pause(int $milliseconds): void
            {
                $this->pauses[] = $milliseconds;
            }
        };
    }

    public function test_a_briefly_refused_connection_is_retried(): void
    {
        $connector = $this->connector(['SQLSTATE[HY000] [2002] Operation not permitted', 'SQLSTATE[HY000] [1040] Too many connections']);

        $this->assertInstanceOf(PDO::class, $connector->createConnection('mysql:host=127.0.0.1', [], []));
        $this->assertSame(3, $connector->attempts);
        $this->assertSame([100, 250], $connector->pauses);
    }

    public function test_it_gives_up_after_about_a_second(): void
    {
        $connector = $this->connector(array_fill(0, 10, 'SQLSTATE[HY000] [2002] Operation not permitted'));

        try {
            $connector->createConnection('mysql:host=127.0.0.1', [], []);
            $this->fail('Expected the connection to fail.');
        } catch (PDOException) {
            $this->assertSame(4, $connector->attempts);
            $this->assertSame(RetryingMySqlConnector::BACKOFF_MS, $connector->pauses);
        }
    }

    public function test_wrong_settings_fail_at_once(): void
    {
        $connector = $this->connector(["SQLSTATE[HY000] [1049] Unknown database 'missing'"]);

        $this->expectException(PDOException::class);
        try {
            $connector->createConnection('mysql:host=127.0.0.1', [], []);
        } finally {
            $this->assertSame(1, $connector->attempts);
        }
    }
}
