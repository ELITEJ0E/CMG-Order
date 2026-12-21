<?php

declare(strict_types=1);

namespace App\Domain\Staff;

/**
 * What a cashier needs a manager's PIN for: every action the hi-fi prototype v0.8 sends through `needApproval`
 * (inventory §4.11). A role that can do one does it on its own and approves it for others (`Role::can`). Whether the
 * action also needs a reason, and from which list, is the action's own rule (B4's reason lists, B5's commands).
 */
enum Permission: string
{
    /** Void a line already sent to the kitchen (`p80-void`, reasons). An unsent line is deleted freely. */
    case VoidSentLine = 'void_sent_line';
    /** Void an unpaid order from the order history (`hdetail`, reasons). */
    case VoidUnpaidOrder = 'void_unpaid_order';
    /** Refund a paid order from the order history, or one paid part of a split (`part-refund`), with reasons. */
    case Refund = 'refund';
    /** Change a line on an order with a part already paid (`sel-line` on a locked line, reasons). */
    case ChangePartPaidOrder = 'change_part_paid_order';
    /** Open the cash drawer with no sale (`p45-open`, drawer reasons). */
    case OpenDrawer = 'open_drawer';
    /** Take cash out of the drawer (`p45-cash` pickup, pickup reasons). */
    case CashPickup = 'cash_pickup';
    /** Add float to the drawer (`p45-cash` float, float reasons). */
    case AddFloat = 'add_float';
    /** Count and close the drawer (`p45-closedrawer`); a variance also needs a reason. */
    case CloseDrawer = 'close_drawer';
    /** Apply a discount the catalogue marks as needing a manager (the prototype's Service Recovery RM 5, `d5`). */
    case ApplyManagerDiscount = 'apply_manager_discount';
    /** Give a staff member their staff meal. */
    case StaffMeal = 'staff_meal';
    /** Issue a full tax invoice (sent to MyInvois). */
    case IssueTaxInvoice = 'issue_tax_invoice';
    /** Turn training mode on. Ending it needs no one. */
    case StartTrainingMode = 'start_training_mode';
    /** Open Counter & modes (the prototype's Manager tools). */
    case OpenCounterSettings = 'open_counter_settings';
    /** Edit the floor plan. */
    case EditFloorPlan = 'edit_floor_plan';
    /** Open the business day once the last one is closed. */
    case OpenBusinessDay = 'open_business_day';
    /** Close a business day: today's, or an overdue one from Lock; with open checks it also needs a reason. */
    case CloseBusinessDay = 'close_business_day';
}
