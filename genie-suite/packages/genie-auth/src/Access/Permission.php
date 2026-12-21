<?php

namespace Genie\Auth\Access;

/**
 * What a staff user may do. Apps check permissions, never role names; roles only bundle them (ADR-021 §8).
 */
enum Permission: string
{
    // Analytical Dashboard
    case ViewDashboard = 'dashboard.view';
    case AdministerDashboard = 'dashboard.administer';
    /** The top bar's Export: a page as a PDF, its cards as Excel with the mart rows behind them. */
    case ExportDashboard = 'dashboard.export';

    // Customer Data Platform (U1 in docs/plans/customer-data-platform/archive/midfi-build/01-product.md)
    case ViewCdp = 'cdp.view';
    case ViewMemberPersonalData = 'members.view_personal';
    case ExportMembers = 'members.export';
    case EditMembers = 'members.edit';
    case DeleteMembers = 'members.delete';
    /** Import Members from a file (CDP HITL 60): thousands of Members' personal data, consent and points at once. */
    case ImportMembers = 'members.import';
    case BuildSegments = 'segments.build';
    case SendBroadcasts = 'broadcasts.send';
    case ManageVouchersAndRewards = 'vouchers_rewards.manage';
    case ManageCampaigns = 'campaigns.manage';
    case AdjustPoints = 'points.adjust';
    case ConfigureLoyalty = 'loyalty.configure';
}
