<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\BusinessDay\Commands\BusinessDayOpened;
use App\Domain\Clock\Commands\StaffClockedIn;
use App\Domain\Clock\Commands\StaffClockedOut;
use App\Domain\Drawer\Commands\CashPickedUp;
use App\Domain\Drawer\Commands\DrawerCounted;
use App\Domain\Drawer\Commands\DrawerOpened;
use App\Domain\Drawer\Commands\DrawerOpenedWithoutSale;
use App\Domain\Drawer\Commands\FloatAdded;
use App\Domain\Order\Commands\BillPrinted;
use App\Domain\Order\Commands\DiscountApplied;
use App\Domain\Order\Commands\DiscountRemoved;
use App\Domain\Order\Commands\LineChanged;
use App\Domain\Order\Commands\LinesAdded;
use App\Domain\Order\Commands\LinesRemoved;
use App\Domain\Order\Commands\LinesTakeawaySet;
use App\Domain\Order\Commands\LineVoided;
use App\Domain\Order\Commands\MemberCaptured;
use App\Domain\Order\Commands\MemberLinked;
use App\Domain\Order\Commands\MemberUnlinked;
use App\Domain\Order\Commands\OrderCancelled;
use App\Domain\Order\Commands\OrderCompleted;
use App\Domain\Order\Commands\OrderHeld;
use App\Domain\Order\Commands\OrderMoved;
use App\Domain\Order\Commands\OrderNoteSet;
use App\Domain\Order\Commands\OrderOpened;
use App\Domain\Order\Commands\OrderRefunded;
use App\Domain\Order\Commands\OrderResumed;
use App\Domain\Order\Commands\OrderSeated;
use App\Domain\Order\Commands\OrdersMerged;
use App\Domain\Order\Commands\OrderVoided;
use App\Domain\Order\Commands\PaymentRefunded;
use App\Domain\Order\Commands\PaymentTaken;
use App\Domain\Order\Commands\ReceiptRequested;
use App\Domain\Order\Commands\RoundSent;
use App\Domain\Order\Commands\RoundStatusSet;
use App\Domain\Order\Commands\RoundUncollected;
use App\Domain\Order\Commands\SplitCleared;
use App\Domain\Order\Commands\SplitSet;
use App\Domain\Order\Commands\TaxInvoiceRequested;
use App\Domain\Training\Commands\TrainingEnded;
use App\Domain\Training\Commands\TrainingStarted;

/**
 * Every command a device can send, by its `type`. A later slice adds its commands here (and a JSON Schema each in
 * resources/contracts/sync/commands, which a test holds to this list).
 */
final class CommandTypes
{
    /** @var list<class-string<Command>> */
    private const COMMANDS = [
        OrderOpened::class,
        LinesAdded::class,
        LineChanged::class,
        LinesRemoved::class,
        OrderNoteSet::class,
        OrderHeld::class,
        OrderResumed::class,
        OrderCancelled::class,
        DiscountApplied::class,
        DiscountRemoved::class,
        PaymentTaken::class,
        OrderCompleted::class,
        ReceiptRequested::class,
        OrderVoided::class,
        OrderRefunded::class,
        PaymentRefunded::class,
        OrderSeated::class,
        RoundSent::class,
        LineVoided::class,
        LinesTakeawaySet::class,
        BillPrinted::class,
        OrderMoved::class,
        OrdersMerged::class,
        SplitSet::class,
        SplitCleared::class,
        MemberLinked::class,
        MemberCaptured::class,
        MemberUnlinked::class,
        TaxInvoiceRequested::class,
        RoundStatusSet::class,
        RoundUncollected::class,
        BusinessDayOpened::class,
        DrawerOpened::class,
        FloatAdded::class,
        CashPickedUp::class,
        DrawerOpenedWithoutSale::class,
        DrawerCounted::class,
        StaffClockedIn::class,
        StaffClockedOut::class,
        TrainingStarted::class,
        TrainingEnded::class,
    ];

    /**
     * The envelope's payload as its command.
     *
     * @throws CommandRejected `unknown_command_type`, `invalid_command`
     */
    public static function parse(CommandEnvelope $envelope): Command
    {
        foreach (self::COMMANDS as $command) {
            if ($command::type() === $envelope->type) {
                return $command::fromPayload($envelope->payload);
            }
        }

        throw CommandRejected::because(RejectionCode::UnknownCommandType, "This server does not know the command type {$envelope->type}.");
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_map(fn (string $command) => $command::type(), self::COMMANDS);
    }
}
