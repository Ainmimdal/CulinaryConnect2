<?php

namespace App\Security;

use Illuminate\Database\Connection;

/**
 * Checks every SQL statement a web request is about to run, before it reaches the database.
 * This is a second layer behind parameterized queries: if somebody adds a raw query with user input
 * by mistake, the usual injection shapes are stopped here. SQLite has no user accounts or GRANT,
 * so this also gives the web app "least privilege": it can never DROP, ALTER, CREATE or ATTACH.
 */
class QueryFirewall
{
    private \WeakMap $attached;

    public function __construct()
    {
        $this->attached = new \WeakMap();
    }

    public function attach(Connection $connection): void
    {
        if (isset($this->attached[$connection])) {
            return;
        }
        $this->attached[$connection] = true;
        $connection->beforeExecuting(function (string $sql) {
            if ($reason = self::problem($sql)) {
                throw new QueryBlocked($reason);
            }
        });
    }

    /** Returns the reason a statement is refused, or null if it is fine. */
    public static function problem(string $sql): ?string
    {
        // Take quoted text out first, so a keyword inside a normal value or column name is not a false alarm.
        $plain = preg_replace(["/'(?:[^']|'')*'/", '/"(?:[^"]|"")*"/', '/`[^`]*`/'], ['§', '#', '#'], $sql);

        return match (true) {
            !preg_match('/^\s*(select|insert|update|delete)\b/i', $plain) => 'statement type not allowed',
            (bool) preg_match('/;\s*\S/', $plain) => 'more than one statement',
            (bool) preg_match('~--|/\*~', $plain) => 'comment in statement',
            str_contains($plain, "'") => 'unbalanced quote',
            (bool) preg_match('/\bunion\b/i', $plain) => 'union not allowed',
            (bool) preg_match('/\bor\s+(§|\d+)\s*(=|like)\s*(§|\d+)/i', $plain) => 'always true condition',
            (bool) preg_match('/\b(sqlite_master|sqlite_schema|information_schema|load_extension|load_file|sleep|benchmark|outfile)\b/i', $sql) => 'forbidden table or function',
            default => null,
        };
    }
}
