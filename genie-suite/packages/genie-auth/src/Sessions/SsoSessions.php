<?php

namespace Genie\Auth\Sessions;

use Illuminate\Contracts\Session\Session;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Which app sessions belong to which Keycloak session, so a back-channel logout can end them.
 *
 * Revocation deletes the row; the app session itself is ended by EndRevokedSsoSessions on its next request.
 * That works with every session driver and survives session ID regeneration.
 */
final class SsoSessions
{
    public const SESSION_KEY = 'genie_auth.sso_session';

    public const TABLE = 'genie_auth_sso_sessions';

    public function __construct(private readonly ConnectionInterface $db, private readonly int $lifetimeMinutes) {}

    public function start(Session $session, string $subject, ?string $sid): void
    {
        $this->rows()->where('created_at', '<', $this->oldestValid())->delete();

        $key = Str::random(64);
        $this->rows()->insert(['key' => $key, 'sid' => $sid, 'subject' => $subject, 'created_at' => Carbon::now()]);
        $session->put(self::SESSION_KEY, $key);
    }

    public function isActive(Session $session): bool
    {
        $key = $session->get(self::SESSION_KEY);

        return is_string($key) && $this->rows()->where('key', $key)->where('created_at', '>=', $this->oldestValid())->exists();
    }

    public function end(Session $session): void
    {
        $key = $session->pull(self::SESSION_KEY);

        if (is_string($key)) {
            $this->rows()->where('key', $key)->delete();
        }
    }

    /**
     * End every app session of one Keycloak session, or of every session of one user when there is no sid.
     */
    public function revoke(?string $sid, ?string $subject): int
    {
        if ($sid !== null) {
            return $this->rows()->where('sid', $sid)->delete();
        }

        return $subject === null ? 0 : $this->rows()->where('subject', $subject)->delete();
    }

    private function rows(): Builder
    {
        return $this->db->table(self::TABLE);
    }

    private function oldestValid(): Carbon
    {
        return Carbon::now()->subMinutes($this->lifetimeMinutes);
    }
}
