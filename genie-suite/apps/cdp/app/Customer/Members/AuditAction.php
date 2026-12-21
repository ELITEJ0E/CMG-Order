<?php

namespace App\Customer\Members;

/**
 * What staff, or the Member themselves, did with the Member's personal data, as kept in the Member's audit trail.
 */
enum AuditAction: string
{
    case Edited = 'edited';
    case Exported = 'exported';

    /** The Member edited their own profile in the mini program or the app (slice 13c, R5), with no staff user. */
    case SelfEdited = 'self_edited';

    /** Anonymise (HITL 10b; PDPA deletion before, slice 14), with the reason staff gave, if any. Kept as `deleted`: rows are history. */
    case Deleted = 'deleted';

    /** Import Members created the Member, or filled fields they had empty (HITL 60): which fields, and the import. */
    case Imported = 'imported';

    /** Staff added the Member in Add Member (HITL 61): which fields they filled. */
    case Added = 'added';
}
