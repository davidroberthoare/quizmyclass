<?php

declare(strict_types=1);

namespace QuizMyClass\Auth;

/**
 * Passwordless sign-in as a fixed set of test accounts, for local development only.
 *
 * Available only when ALL of these hold, so a hosted site never offers it, even if it is
 * misconfigured as "development": the environment is development, PHP's built-in server is
 * running (never Apache or FPM), the request comes from this machine, it was addressed to a
 * loopback host name, and no proxy forwarded it.
 */
final class LocalTestLogin
{
    /** Key => display name. Roles are per quiz: whoever creates a quiz is its teacher. */
    public const ACCOUNTS = [
        'teacher' => 'Test Teacher',
        'student1' => 'Test Student 1',
        'student2' => 'Test Student 2',
        'student3' => 'Test Student 3',
    ];

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $server normally $_SERVER
     */
    public static function isAvailable(array $config, array $server, string $sapi = PHP_SAPI): bool
    {
        foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_HOST', 'HTTP_FORWARDED', 'HTTP_X_REAL_IP'] as $header) {
            if (isset($server[$header])) {
                return false;
            }
        }

        return ($config['app']['environment'] ?? '') === 'development'
            && $sapi === 'cli-server'
            && in_array($server['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
            && preg_match('/^(127\.0\.0\.1|localhost|\[::1\])(:\d+)?$/iD', (string) ($server['HTTP_HOST'] ?? '')) === 1;
    }

    /**
     * Profile for a test account. Google subjects are numeric, so the "local-test:" prefix can
     * never collide with a real user.
     *
     * @return array{sub: string, email: string, name: string}|null
     */
    public static function profile(string $key): ?array
    {
        if (!isset(self::ACCOUNTS[$key])) {
            return null;
        }

        return ['sub' => 'local-test:' . $key, 'email' => $key . '@local.test', 'name' => self::ACCOUNTS[$key]];
    }
}
