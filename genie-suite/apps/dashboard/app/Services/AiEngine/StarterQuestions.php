<?php

namespace App\Services\AiEngine;

use App\Data\Ask\TradingPhase;
use App\Services\Dashboard\BusinessDay;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Ask Beely's three starter questions (Today's Brief + Ask Beely Guidelines
 * v1.0, §3.0): now, where and trend, one each, written for where the
 * merchant's day stands. The day's phase comes from the trading hours in
 * ai_engine.starters until the back office supplies each Tenant's own; with
 * the demo on (ai_engine.starters.demo), a phase picked in the panel wins.
 *
 * The pick is kept in the cache by user, not in the session: Laravel saves
 * the whole session after each request, so a slower request begun before the
 * pick (the dashboard's deferred cards) would write the old one back.
 */
class StarterQuestions
{
    private const DEMO_PHASE_KEY = 'ask.starters_demo_phase.user.';

    /**
     * @return list<string>
     */
    public function questions(): array
    {
        return $this->for($this->phase(), BusinessDay::today());
    }

    /**
     * The questions for a phase of `$today`, comparing with the same weekday a
     * week before, as the dashboard does.
     *
     * @return list<string>
     */
    public function for(TradingPhase $phase, Carbon $today): array
    {
        $day = $today->dayName;

        return match ($phase) {
            TradingPhase::BeforeOpening => [
                __('How did yesterday close against last :day?', ['day' => $today->copy()->subDay()->dayName]),
                __('Which outlets fell furthest below usual yesterday?'),
                __('How did the last 28 days compare with the 28 before?'),
            ],
            TradingPhase::DuringTrading => [
                __('How are today\'s sales so far against last :day?', ['day' => $day]),
                __('Which outlets are furthest behind pace today?'),
                __('How did the last 28 days compare with the 28 before?'),
            ],
            TradingPhase::AfterClose => [
                __('How did today close against last :day?', ['day' => $day]),
                __('Which outlets and channels led today?'),
                __('How is this week tracking against last week?'),
            ],
        };
    }

    /**
     * The phase the questions are written for: the demo's pick, else the
     * trading hours' phase now.
     */
    public function phase(): TradingPhase
    {
        $picked = $this->demo() ? Cache::get($this->demoPhaseKey()) : null;

        return (is_string($picked) ? TradingPhase::tryFrom($picked) : null) ?? $this->phaseNow();
    }

    public function demo(): bool
    {
        return (bool) config('ai_engine.starters.demo');
    }

    /** Demo only: the phase picked in the panel, kept for the signed-in user. */
    public function pickDemoPhase(TradingPhase $phase): void
    {
        Cache::forever($this->demoPhaseKey(), $phase->value);
    }

    private function demoPhaseKey(): string
    {
        return self::DEMO_PHASE_KEY.(auth()->id() ?? session()->getId());
    }

    private function phaseNow(): TradingPhase
    {
        $now = Carbon::now(config('dashboard.business_timezone'))->format('H:i');

        return match (true) {
            $now < (string) config('ai_engine.starters.opens_at') => TradingPhase::BeforeOpening,
            $now < (string) config('ai_engine.starters.closes_at') => TradingPhase::DuringTrading,
            default => TradingPhase::AfterClose,
        };
    }
}
