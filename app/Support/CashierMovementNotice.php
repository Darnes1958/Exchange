<?php

namespace App\Support;

use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class CashierMovementNotice
{
    public const SESSION_KEY = 'cashier_movement_serials';

    /**
     * حركات صراف سُجّلت داخل معاملة ولم يُؤكَّد حفظها بعد.
     *
     * @var list<array{connection: string, level: int, serial: string, title: string}>
     */
    private static array $waiting = [];

    public static function remember(string $connection, string $serial, string $title): void
    {
        $serial = trim($serial);

        if ($serial === '') {
            return;
        }

        $callback = static function () use ($serial, $title): void {
            self::queue($serial, $title);
        };

        $db = DB::connection($connection);

        if ($db->transactionLevel() === 0) {
            $callback();

            return;
        }

        $db->afterCommit($callback);

        if (app()->runningUnitTests()) {
            self::waitUntilTestTransactionSettles($connection, $db->transactionLevel(), $serial, $title);
        }
    }

    public static function queue(string $serial, string $title): void
    {
        $items = self::peek();

        foreach ($items as $item) {
            if ($item['serial'] === $serial) {
                return;
            }
        }

        $items[] = [
            'serial' => $serial,
            'title' => $title,
        ];

        session()->put(self::SESSION_KEY, $items);
    }

    /**
     * @return list<array{serial: string, title: string}>
     */
    public static function peek(): array
    {
        $items = session()->get(self::SESSION_KEY, []);

        if (! is_array($items)) {
            return [];
        }

        $ready = [];

        foreach ($items as $item) {
            if (! is_array($item) || ! filled($item['serial'] ?? null)) {
                continue;
            }

            $ready[] = [
                'serial' => (string) $item['serial'],
                'title' => (string) ($item['title'] ?? ''),
            ];
        }

        return $ready;
    }

    public static function pending(): bool
    {
        return self::peek() !== [];
    }

    public static function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    private static function waitUntilTestTransactionSettles(string $connection, int $level, string $serial, string $title): void
    {
        if (! app()->bound(self::class)) {
            self::$waiting = [];
            app()->instance(self::class, true);

            Event::listen(TransactionCommitted::class, function (TransactionCommitted $event): void {
                if ($event->connection->transactionLevel() > 1) {
                    return;
                }

                self::releaseWaiting($event->connectionName, $event->connection->transactionLevel());
            });

            Event::listen(TransactionRolledBack::class, function (TransactionRolledBack $event): void {
                self::cancelWaiting($event->connectionName, $event->connection->transactionLevel());
            });
        }

        self::$waiting[] = [
            'connection' => $connection,
            'level' => $level,
            'serial' => $serial,
            'title' => $title,
        ];
    }

    private static function releaseWaiting(string $connection, int $level): void
    {
        $remaining = [];

        foreach (self::$waiting as $item) {
            if ($item['connection'] === $connection && $item['level'] > $level) {
                self::queue($item['serial'], $item['title']);

                continue;
            }

            $remaining[] = $item;
        }

        self::$waiting = $remaining;
    }

    private static function cancelWaiting(string $connection, int $level): void
    {
        self::$waiting = array_values(array_filter(
            self::$waiting,
            fn (array $item): bool => ! ($item['connection'] === $connection && $item['level'] > $level),
        ));
    }
}
