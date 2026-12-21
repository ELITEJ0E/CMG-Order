<?php

namespace App\Customer\Loyalty;

use App\Customer\BusinessDay;
use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLog;
use App\Customer\CustomerDatabase;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Saves staff's loyalty settings as the programme's next version (D9, R1), with who saved them, to start now or at
 * the start of a later business day (HITL 39). A save cancels the version waiting to start, if there is one: the
 * settings saved are the whole programme, so they take its place. Settings the same as the programme in force add no
 * version; they still cancel the one waiting. Each version is in the Change Log (HITL 64) with the settings that
 * change from the programme in force, or from the defaults for the first, and the day it starts; so is each cancel.
 */
final class SaveProgramme
{
    public function __construct(private readonly ChangeLog $log) {}

    /**
     * @param  array<string, mixed>  $settings  ProgrammeVersion::SETTINGS, validated
     * @param  CarbonImmutable|null  $startsOn  the business day it starts on; null or today for now
     *
     * @throws ValidationException when someone else saved or cancelled a version at the same moment
     */
    public function handle(array $settings, User $by, ?CarbonImmutable $startsOn = null): ProgrammeVersion
    {
        $settings['points_per_ringgit'] = number_format((float) $settings['points_per_ringgit'], 2, '.', '');

        return $this->once(function () use ($settings, $by, $startsOn): ProgrammeVersion {
            $current = ProgrammeVersion::current();
            $waiting = ProgrammeVersion::waiting();
            $later = $startsOn !== null && $startsOn->toDateString() > BusinessDay::today()->toDateString();

            if ($waiting !== null && $later && $waiting->settings() == $settings && $waiting->startsOn()->isSameDay($startsOn)) {
                return $waiting;
            }

            // Nothing to change from the programme in force: no version, and none waiting either.
            if ($current->version > 0 && $current->settings() == $settings) {
                if ($waiting !== null) {
                    $this->cancelVersion($waiting, $by);
                }

                return $current;
            }

            $version = ProgrammeVersion::query()->create([
                ...$settings,
                'version' => ProgrammeVersion::nextNumber(),
                'user_id' => $by->id,
                // 00:00 in Malaysia, stored as the moment it is.
                'starts_at' => $later ? $startsOn->shiftTimezone(BusinessDay::TIMEZONE)->startOfDay()->utc() : now(),
            ]);

            if ($waiting !== null) {
                $this->cancelVersion($waiting, $by, $version);
            }

            $before = $current->settings();
            $after = $version->settings();
            $changes = [];

            foreach (ProgrammeVersion::SETTINGS as $setting) {
                if ($before[$setting] != $after[$setting]) {
                    $changes[$setting] = [$before[$setting], $after[$setting]];
                }
            }

            $this->log->record($by->id, ChangeArea::Loyalty, 'loyalty.save', ['loyalty_programme', $version->version], $changes, $version->startsOn());

            return $version;
        });
    }

    /**
     * Cancels the version waiting to start, so the programme in force stays as it is.
     *
     * @throws ValidationException when there is none waiting, or someone else saved or cancelled one at the same moment
     */
    public function cancel(User $by): void
    {
        $this->once(function () use ($by): void {
            $waiting = ProgrammeVersion::waiting() ?? throw ValidationException::withMessages(['waiting' => __('No change is waiting to start. Reload the page to see the rules now.')]);

            $this->cancelVersion($waiting, $by);
        });
    }

    private function cancelVersion(ProgrammeVersion $waiting, User $by, ?ProgrammeVersion $replacedBy = null): void
    {
        ProgrammeCancellation::query()->create([
            'version' => $waiting->version,
            'user_id' => $by->id,
            'replaced_by' => $replacedBy?->version,
            'cancelled_at' => now(),
        ]);

        // A version that takes its place says so itself; one cancelled on its own is a change of its own.
        if ($replacedBy === null) {
            $this->log->record($by->id, ChangeArea::Loyalty, 'loyalty.cancel', ['loyalty_programme', $waiting->version], [
                'starts_on' => [$waiting->startsOn()->toDateString(), null],
            ]);
        }
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $change
     * @return T
     */
    private function once(\Closure $change): mixed
    {
        try {
            return CustomerDatabase::transaction($change);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['enabled' => __('Someone else saved the settings just now. Reload the page to see them.')]);
        }
    }
}
