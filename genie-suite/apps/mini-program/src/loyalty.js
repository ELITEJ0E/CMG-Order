/**
 * Hungry House tiers, from data-pipeline/dbt/dashboard/seeds/seed_eios_hh_loyalty_tiers.csv. The POC has no redemption and no
 * 12-month window, so a Member's balance is also the points that qualify them for a tier.
 */
export const TIERS = [
    { name: 'Bronze', from: 0, pointsPerRm: 1 },
    { name: 'Silver', from: 500, pointsPerRm: 1.25 },
    { name: 'Gold', from: 1500, pointsPerRm: 1.5 },
    { name: 'Platinum', from: 3500, pointsPerRm: 2 },
];

export function tierFor(points) {
    return TIERS.findLast((tier) => points >= tier.from);
}

/** The next tier up and how many points it still needs, or null at the top tier. */
export function nextTier(points) {
    const next = TIERS.find((tier) => tier.from > points);

    return next ? { name: next.name, pointsToGo: next.from - points } : null;
}

/** Points an order earns at the Member's current tier: whole points, rounded down. */
export function pointsEarned(points, amountRm) {
    return Math.floor(amountRm * tierFor(points).pointsPerRm);
}

const number = new Intl.NumberFormat('en-MY');

/**
 * The WalletWallet pass body for a Member. The same body creates the pass and, on every points change, replaces it
 * (a PUT replaces the whole stored pass). It carries no personal data: WalletWallet and both wallets see only the
 * Member number, points and tier.
 */
export function passBody(member, { menuUrl } = {}) {
    const tier = tierFor(member.points);
    const next = nextTier(member.points);

    return {
        logoText: 'Hungry House',
        organizationName: 'Hungry House',
        description: 'Hungry House rewards card',
        colorPreset: 'orange',
        sharingProhibited: true,
        barcodeValue: member.number,
        barcodeFormat: 'QR',
        barcodeAltText: member.number,
        headerFields: [{ label: 'POINTS', value: number.format(member.points), changeMessage: 'You now have %@ points' }],
        primaryFields: [{ label: 'TIER', value: tier.name, changeMessage: 'Welcome to %@' }],
        secondaryFields: [
            { label: 'MEMBER NO', value: member.number },
            { label: 'NEXT TIER', value: next ? `${number.format(next.pointsToGo)} pts to ${next.name}` : 'Top tier' },
        ],
        backFields: menuUrl ? [{ label: 'Menu', value: menuUrl }] : [],
        // Created blank so the first real message shows as a lock-screen banner (WalletWallet's "Send a notification").
        notification: ' ',
    };
}
