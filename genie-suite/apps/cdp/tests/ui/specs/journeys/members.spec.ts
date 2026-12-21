import { expect, open, seeded, test } from '../../fixtures';

/**
 * Member journeys: staff change a Member at their request. They run after every read-only spec (the journeys project);
 * the next run starts from fresh data.
 */
test('staff mark a Member Do Not Direct Market: their consent is withdrawn, and the profile says who recorded it', async ({ page }) => {
    await open(page, `/members/${seeded().consented}`);
    await expect(page.getByTestId('marketing')).not.toContainText('No consent');

    await page.getByTestId('member-more').click();
    await page.getByTestId('do-not-market').click();
    await page.getByTestId('do-not-market-via').click();
    await page.getByTestId('do-not-market-via-hq_crm').click();
    await page.getByTestId('confirm-do-not-market').click();

    await expect(page.getByTestId('marketing')).toContainText('Do Not Direct Market');
    await expect(page.getByTestId('do-not-market-info')).toContainText('HQ CRM request, recorded by');
    await expect(page.getByTestId('reach')).toHaveText('None (marked Do Not Direct Market)');

    // Nothing left to withdraw: the More menu offers Allow Marketing Again instead (v1.1), which gives back what it took.
    await page.getByTestId('member-more').click();
    await expect(page.getByTestId('replace-phone')).toBeVisible();
    await expect(page.getByTestId('do-not-market')).toHaveCount(0);
    await page.getByTestId('allow-marketing').click();
    await expect(page.getByTestId('do-not-market-form')).toContainText('Only do this when the member has asked to receive marketing again.');
    await expect(page.getByTestId('do-not-market-via')).toHaveCount(0);
    await page.getByTestId('confirm-do-not-market').click();

    await expect(page.getByTestId('do-not-market-form')).toHaveCount(0);
    await expect(page.getByTestId('marketing')).not.toContainText('Do Not Direct Market');
    await expect(page.getByTestId('reach')).not.toHaveText('None (marked Do Not Direct Market)');
    await page.getByTestId('member-more').click();
    await expect(page.getByTestId('do-not-market')).toBeVisible();
    await expect(page.getByTestId('allow-marketing')).toHaveCount(0);
});

test("a Member's profile reads as v1.1: Adjust Points' reasons, WhatsApp in Can Be Messaged On, What They Order ranked, the Points tab", async ({ page }) => {
    await open(page, `/members/${seeded().member}`);

    // Can Be Messaged On names WhatsApp, either as a channel or why not.
    await expect(page.getByTestId('reach').locator('[data-test="reach-whatsapp"], [data-test="reach-no-whatsapp"]')).toHaveCount(1);

    // What They Order: a ranking with its bars, top five at most.
    const top = page.getByTestId('top-items');
    await expect(top.locator('thead th')).toHaveText(['No.', 'Item', 'Orders', 'Share']);
    expect(await top.locator('.data-tbl-bar').count()).toBeLessThanOrEqual(5);

    // Adjust Points: a reason from v1.1's list.
    await page.getByTestId('adjust-points').click();
    await expect(page.getByTestId('adjust-points-hint')).toContainText(/^A balance cannot go below zero\. This member has [\d,]+ points\.$/);
    await page.getByTestId('adjust-points-note').click();
    await expect(page.getByRole('option')).toHaveText(['Points missed on an offline order', 'Service recovery', 'Duplicate points reversed', 'Other']);
    await page.keyboard.press('Escape');
    await page.keyboard.press('Escape');
    await expect(page.getByTestId('adjust-points-form')).toHaveCount(0);

    // The Points tab: Points Ledger, then what they used their points (and Vouchers, with the app) on.
    const tab = page.getByTestId('tab-points');
    await expect(tab).toHaveText(/^Points( and Vouchers)?$/);
    await tab.click();
    await expect(page.getByTestId('points')).toContainText('How Points Held was arrived at, all time');
    await expect(page.getByTestId('reconciliation-earned')).toContainText(/^Earned on [\d,]+ Orders?/);
    const used = page.getByTestId('points-used');
    await expect(used).toContainText(/Points (and Vouchers )?Used/);
    await expect(used).toContainText(/(\d+ uses?, all time|Nothing used yet)/);

    if ((await used.locator('table').count()) > 0) {
        await expect(used.locator('thead th')).toHaveText(['What', 'Date', 'Where', 'Points']);
    }
});

test("Recency reads as v1.1: Members bold, each Rhythm with its Members, 3-day bars, and Cadence kept when narrow", async ({ page }) => {
    await open(page, '/lifecycle/recency');
    // v1.1 `.rd-one`: the count is a `<b>` in a regular cell.
    const members = page.getByTestId('bands').getByTestId('members').first().locator('b');
    expect(Number(await members.evaluate((element) => getComputedStyle(element).fontWeight))).toBeGreaterThanOrEqual(600);
    await expect(page.getByTestId('bands').locator('th.cadence-col')).toBeVisible();

    await page.getByRole('button', { name: /All Rhythms/ }).first().click();
    const weekly = page.getByTestId('rhythm-weekly');
    await expect(weekly).toHaveText(/^Weekly, [\d,]+\s*$/);
    const count = (await weekly.textContent())!.trim().replace(/^Weekly, /, '');
    await weekly.click();
    await expect(page).toHaveURL(/rhythm=weekly/);
    await expect(page.getByText(`Weekly only, ${count} members`)).toBeVisible();

    await page.getByTestId('axis').getByRole('button', { name: 'Days' }).click();
    await expect(page).toHaveURL(/axis=days/);
    await expect(page.getByTestId('bins').locator('[aria-pressed="true"]')).toHaveText('3 days');
});

test("a Recency band's row opens its drawer, where its Segment and Campaign are (v1.1 gaps W20)", async ({ page }) => {
    await open(page, '/lifecycle/recency?period=91');
    const bands = page.getByTestId('bands');
    // The Segment column is the drawer's now: a chevron in its place.
    await expect(bands.locator('[data-test^="segment-"]')).toHaveCount(0);
    await expect(bands.getByTestId('band-lapsing').locator('td.rank-tbl-go svg')).toHaveCount(1);

    await bands.getByTestId('band-lapsing').locator('td.rank-tbl-go').click();
    const drawer = page.getByTestId('band-drawer');
    await expect(drawer.getByRole('heading', { level: 2 })).toHaveText('Lapsing');
    await expect(drawer.getByTestId('band-members').locator('b')).toHaveText((await bands.getByTestId('band-lapsing').getByTestId('members').textContent())!.trim());
    await expect(drawer.getByTestId('band-actions').locator('a')).toHaveText(['Message These Members', /^(Open Segment|Save as Segment)$/, 'View These Members']);
    // On the page's dates: the Segment opens on them; the members list and the builder take none.
    expect(new URL((await drawer.getByTestId('band-segment').getAttribute('href'))!, 'http://cdp.invalid').searchParams.get('period')).toBe('91');

    await drawer.getByTestId('band-close').click();
    await expect(drawer).toHaveCount(0);

    // The name is a button for the keyboard.
    await bands.getByRole('button', { name: 'Open At risk Members' }).focus();
    await page.keyboard.press('Enter');
    await expect(drawer.getByRole('heading', { level: 2 })).toHaveText('At risk');
    await drawer.getByTestId('band-view').click();
    await expect(page).toHaveURL(/\/members\?filter(%5B|\[)stage(%5D|\])=at_risk$/);
});

test('an admin anonymises a Member: their profile keeps only the Member ID and orders, and they move to the Closed tab', async ({ page }) => {
    await open(page, `/members/${seeded().anonymisable}`);
    await page.getByTestId('member-more').click();
    await page.getByTestId('anonymise-member').click();
    await page.getByTestId('anonymise-reason').fill('Asked by email');
    await page.getByTestId('confirm-anonymise').click();

    await expect(page.getByTestId('member-heading')).toHaveText(/^CUS-\d+$/);
    const code = (await page.getByTestId('member-heading').textContent())!.trim();
    await expect(page.getByTestId('anonymised-note')).toHaveText("Anonymised accounts can't be changed");
    await expect(page.getByTestId('member-more')).toHaveCount(0);

    await open(page, '/members');
    await page.getByRole('searchbox').fill(code);
    await expect(page.getByTestId('no-members')).toBeVisible();

    await page.getByTestId('tab-closed').click();
    await expect(page.getByTestId(`member-${seeded().anonymisable}`)).toHaveText(code);
});

test('staff add a Member: the code the customer reads out, then the Member on All Members, added by staff', async ({ page }) => {
    await open(page, '/members');
    await page.getByTestId('add-member').click();
    await page.getByTestId('add-member-phone').fill('010-000 0009');
    await page.getByTestId('add-member-name').fill('Nur Aisyah');
    await page.getByTestId('add-member-consent-sms').check();
    await page.getByTestId('add-member-send').click();

    await expect(page.getByTestId('add-member-code-form')).toContainText('+6010-0000009');
    await page.getByTestId('add-member-code').fill('246810');
    await page.getByTestId('add-member-confirm').click();
    await expect(page.getByTestId('add-member-code-form')).toHaveCount(0);

    await page.getByRole('searchbox').fill('Nur Aisyah');
    await expect(page.getByTestId('members-card')).toContainText('Nur Aisyah');

    // The same number again names whose it is instead of sending a code.
    await page.getByTestId('add-member').click();
    await page.getByTestId('add-member-phone').fill('+60 10-000 0009');
    await page.getByTestId('add-member-send').click();
    await expect(page.getByTestId('add-member-existing')).toContainText('This number already belongs to Nur Aisyah.');
});

test('support change a Member\'s tier with a reason: the profile shows it, and moving down says what it takes away', async ({ page }) => {
    await open(page, `/members/${seeded().consented}`);
    await page.getByTestId('member-more').click();
    await page.getByTestId('change-tier').click();

    await page.getByTestId('change-tier-tier').click();
    await page.getByTestId('change-tier-tier-PLATINUM').click();
    await expect(page.getByTestId('change-tier-down')).toHaveCount(0);
    await page.getByTestId('change-tier-note').fill('Complaint goodwill');
    await page.getByTestId('change-tier-save').click();

    await expect(page.getByTestId('change-tier-form')).toHaveCount(0);
    await expect(page.getByTestId('member-tier-link')).toHaveText('Platinum');

    // From Platinum, moving down warns before it happens.
    await page.getByTestId('member-more').click();
    await page.getByTestId('change-tier').click();
    await page.getByTestId('change-tier-tier').click();
    await page.getByTestId('change-tier-tier-BRONZE').click();
    await expect(page.getByTestId('change-tier-down')).toContainText('Moving down takes away the Platinum benefits from today.');
});

test('staff replace a Member\'s mobile number: a code to the new number, and nothing changes until the member reads it out', async ({ page }) => {
    await open(page, `/members/${seeded().addressed}`);
    const before = (await page.getByTestId('member-heading').textContent())!.trim();

    await page.getByTestId('member-more').click();
    await page.getByTestId('replace-phone').click();
    await expect(page.getByTestId('replace-phone-guard')).toContainText(`The old number, ${before}, is released.`);

    // The number on the account now is not a new one.
    await page.getByTestId('replace-phone-number').fill(before);
    await page.getByTestId('replace-phone-send').click();
    await expect(page.getByTestId('replace-phone-form')).toContainText('This is the number on the account now. Enter the new one.');

    await page.getByTestId('replace-phone-number').fill('010-000 0008');
    await page.getByTestId('replace-phone-send').click();
    await expect(page.getByTestId('replace-phone-code-form')).toContainText('+6010-0000008');

    // A wrong code changes nothing.
    await page.getByTestId('replace-phone-code').fill('000000');
    await page.getByTestId('replace-phone-confirm').click();
    await expect(page.getByTestId('replace-phone-code-form').getByRole('alert')).toContainText('That code doesn\'t match.');
    await expect(page.getByTestId('member-heading')).toHaveText(before);

    await page.getByTestId('replace-phone-code').fill('135790');
    await page.getByTestId('replace-phone-confirm').click();
    await expect(page.getByTestId('replace-phone-code-form')).toHaveCount(0);
    await expect(page.getByTestId('member-heading')).toHaveText('+6010-0000008');
});
