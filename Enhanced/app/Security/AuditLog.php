<?php

namespace App\Security;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Security log where every row contains a keyed hash of the row before it (a hash chain).
 * Changing or removing a row in the middle breaks the chain and verify() reports it.
 * Database triggers also refuse UPDATE and DELETE on the table.
 */
class AuditLog
{
    private const START = 'start';

    public static function record(string $event, array $details = [], ?int $userId = null): void
    {
        try {
            DB::transaction(function () use ($event, $details, $userId) {
                $row = [
                    'event' => $event,
                    'user_id' => $userId ?? Auth::id(),
                    'ip' => request()->ip(),
                    'details' => mb_strcut(json_encode($details, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), 0, 1000),
                    'created_at' => now()->format('Y-m-d H:i:s'),
                ];
                $previous = DB::table('security_logs')->orderByDesc('id')->lockForUpdate()->value('hash') ?? self::START;
                DB::table('security_logs')->insert($row + ['previous_hash' => $previous, 'hash' => self::hash($previous, $row)]);
            });
        } catch (\Throwable $e) {
            // Logging must never take the site down, so fall back to the log file.
            Log::error('Security log failed: ' . $e->getMessage(), ['event' => $event]);
        }
    }

    /** @return int|null id of the first bad row, or null when the chain is intact */
    public static function firstBrokenRow(): ?int
    {
        $previous = self::START;
        foreach (DB::table('security_logs')->orderBy('id')->cursor() as $r) {
            $row = [
                'event' => $r->event,
                'user_id' => $r->user_id,
                'ip' => $r->ip,
                'details' => $r->details,
                'created_at' => $r->created_at,
            ];
            if ($r->previous_hash !== $previous || !hash_equals(self::hash($previous, $row), $r->hash)) {
                return $r->id;
            }
            $previous = $r->hash;
        }
        return null;
    }

    private static function hash(string $previous, array $row): string
    {
        $row['user_id'] = $row['user_id'] === null ? null : (int) $row['user_id'];
        return hash_hmac('sha256', $previous . '|' . json_encode($row), config('app.key'));
    }
}
