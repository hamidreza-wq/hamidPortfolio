<?php

namespace App\Database;

use Exception;
use Illuminate\Database\Connectors\MySqlConnector;

/**
 * Hostinger's shared MySQL server briefly refuses new connections when many requests arrive in the
 * same second ("SQLSTATE[HY000] [2002] Operation not permitted", "Too many connections"). Laravel
 * gives up on the first refusal, so every visitor in that second got an error page and the log
 * filled with dozens of copies. This connector waits a moment and tries again a few times first.
 */
class RetryingMySqlConnector extends MySqlConnector
{
    /** Pauses before each new attempt, in milliseconds (about one second in total). */
    public const BACKOFF_MS = [100, 250, 600];

    /** Messages that mean "the server is busy right now", not "the settings are wrong". */
    private const TRANSIENT = [
        'Operation not permitted',
        'Connection refused',
        'Too many connections',
        'Resource temporarily unavailable',
        'max_user_connections',
        'Connection timed out',
        'server has gone away',
        'Lost connection',
    ];

    public function createConnection($dsn, array $config, array $options)
    {
        $attempt = 0;
        while (true) {
            try {
                return parent::createConnection($dsn, $config, $options);
            } catch (Exception $exception) {
                if ($attempt >= count(self::BACKOFF_MS) || ! self::isTransient($exception)) {
                    throw $exception;
                }
                $this->pause(self::BACKOFF_MS[$attempt++]);
            }
        }
    }

    public static function isTransient(Exception $exception): bool
    {
        $message = $exception->getMessage();
        foreach (self::TRANSIENT as $needle) {
            if (stripos($message, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    protected function pause(int $milliseconds): void
    {
        usleep($milliseconds * 1000);
    }
}
