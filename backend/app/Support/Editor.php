<?php

namespace App\Support;

final class Editor
{
    /**
     * Stack of explicit legacy editor IDs active during jobs, commands, or actions.
     *
     * @var list<int|null>
     */
    private static array $stack = [];

    /**
     * Execute a callback while acting as the given legacy tbl_user.id.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function actAs(?int $userId, callable $callback): mixed
    {
        self::$stack[] = $userId;

        try {
            return $callback();
        } finally {
            array_pop(self::$stack);
        }
    }

    /**
     * Determine whether an explicit editor override is active.
     */
    public static function hasOverride(): bool
    {
        return self::$stack !== [];
    }

    /**
     * Get the current overridden legacy tbl_user.id, if any.
     */
    public static function currentId(): ?int
    {
        if (self::$stack === []) {
            return null;
        }

        return self::$stack[array_key_last(self::$stack)];
    }
}
