<?php

use App\Automations\CheckRhythms;
use App\Automations\RunAutomations;
use App\Campaigns\AdvanceCampaigns;
use App\Campaigns\DispatchBroadcasts;
use App\Customer\Api\IdempotencyKey;
use App\Customer\BusinessDay;
use App\Customer\Loyalty\ExpirePoints;
use App\Customer\Loyalty\GiveTierRewards;
use App\Customer\Loyalty\ReviewTiers;
use App\Customer\Members\Imports\PruneMemberImports;
use App\Customer\Members\Imports\ResumeMemberImports;
use App\Customer\Messaging\FailStuckSms;
use App\Customer\Messaging\ReleaseHeldSms;
use App\Customer\Moments\RecordMoments;
use App\Customer\Otp\OtpChallenge;
use App\Customer\Pos\PosEvent;
use App\Customer\Pos\RetryPosEvents;
use App\Customer\Push\FailStuckPush;
use App\Customer\Push\InactivateStaleDevices;
use App\Customer\Push\ReleaseHeldPush;
use App\Customer\Referrals\GiveReferralRewards;
use App\Customer\Reservations\ExpireReservations;
use App\Customer\Whatsapp\FailStuckWhatsapp;
use App\Customer\Whatsapp\ReleaseHeldWhatsapp;
use App\Export\WorkbookExport;
use App\Segments\EvaluateSegments;
use Illuminate\Database\Console\PruneCommand;
use Illuminate\Support\Facades\Schedule;

// Idempotency keys after 72 hours, and one-time codes after a day (slice 13b). POS events are kept: see PosEvent.
Schedule::command(PruneCommand::class, ['--model' => [IdempotencyKey::class, OtpChallenge::class]])->daily();
// The top bar's Excel exports, with their files, once they have had their day (WorkbookExport).
Schedule::command(PruneCommand::class, ['--model' => [WorkbookExport::class]])->hourly();

// Import Members (HITL 60): an import whose job was lost goes on, and a file's personal data is kept no longer than
// needed: drafts after a day, held rows 30 days after their import ended.
Schedule::command(ResumeMemberImports::class)->everyFiveMinutes();
// Hourly, so an upload never started lasts a day, not up to two (HITL 68).
Schedule::command(PruneMemberImports::class)->hourly();

// A POS event whose job was lost is queued again.
Schedule::command(RetryPosEvents::class, ['--stale'])->hourly();

// Loyalty (slice 6): reservations held past their expiry are let go, and each new Malaysian day expires the
// points lots due on it, then reviews the tiers whose 12 months are up.
Schedule::command(ExpireReservations::class)->everyFiveMinutes();
Schedule::command(ExpirePoints::class)->dailyAt('00:05')->timezone(BusinessDay::TIMEZONE)->withoutOverlapping();
Schedule::command(ReviewTiers::class)->dailyAt('00:20')->timezone(BusinessDay::TIMEZONE)->withoutOverlapping();
// Tier rewards (HITL 40): after the review, so each Member is given at the tier they are on that day.
Schedule::command(GiveTierRewards::class)->dailyAt('00:40')->timezone(BusinessDay::TIMEZONE)->withoutOverlapping();
// Referrals (D5): first orders a job missed, and rewards that could not be given yet, tried again.
Schedule::command(GiveReferralRewards::class)->dailyAt('00:50')->timezone(BusinessDay::TIMEZONE)->withoutOverlapping();

// Segments (slice 8c): each Segment runs once the night's Member facts are built, and who entered and left is
// recorded. Between refreshes it finds nothing to queue.
Schedule::command(EvaluateSegments::class)->everyFifteenMinutes()->withoutOverlapping();

// Messaging Rules (slice 10, D10): SMS held for the quiet hours are queued once they end.
Schedule::command(ReleaseHeldSms::class)->everyMinute()->withoutOverlapping();

// SMS left sending by a worker that stopped (slice 9): failed, so they stop counting against the frequency cap.
Schedule::command(FailStuckSms::class)->everyFiveMinutes();

// Push (slice 9c): held pushes go out once the quiet hours end, and stuck ones are failed, as for SMS.
Schedule::command(ReleaseHeldPush::class)->everyMinute()->withoutOverlapping();
Schedule::command(FailStuckPush::class)->everyFiveMinutes();

// WhatsApp (K2b): held for the quiet hours or the account's daily limit, then queued again; stuck ones failed.
Schedule::command(ReleaseHeldWhatsapp::class)->everyMinute()->withoutOverlapping();
Schedule::command(FailStuckWhatsapp::class)->everyFiveMinutes();

// Phones whose app has not sent its push token for 60 days are set inactive, weekly (slice 9c, D20).
Schedule::command(InactivateStaleDevices::class)->weeklyOn(1, '03:00')->timezone(BusinessDay::TIMEZONE)->withoutOverlapping();

// Member Moments (slice 10, D12): each new Malaysian day's birthdays and lapses, for the Automations.
Schedule::command(RecordMoments::class)->dailyAt('00:30')->timezone(BusinessDay::TIMEZONE)->withoutOverlapping();

// Campaigns and Automations (slice 10): Campaigns' Broadcasts go out at their time (slice 10b), Automations act on new
// Moments, and once a night's facts are built the Usual Gaps the lapsed trigger reads are compared with the
// warehouse's (D13).
Schedule::command(DispatchBroadcasts::class)->everyMinute()->withoutOverlapping();
// A Campaign's clock (K1): self-promote Campaigns start and end on their days, others end 14 days after their last send.
Schedule::command(AdvanceCampaigns::class)->hourly()->withoutOverlapping();
Schedule::command(RunAutomations::class)->everyFiveMinutes()->withoutOverlapping();
Schedule::command(CheckRhythms::class)->hourly()->withoutOverlapping();
