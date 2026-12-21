import { test } from 'node:test';
import assert from 'node:assert/strict';
import { nextTier, passBody, pointsEarned, tierFor } from '../src/loyalty.js';
import { malaysianMobile } from '../src/phone.js';

test('tiers follow the Hungry House thresholds', () => {
    assert.equal(tierFor(0).name, 'Bronze');
    assert.equal(tierFor(499).name, 'Bronze');
    assert.equal(tierFor(500).name, 'Silver');
    assert.equal(tierFor(3500).name, 'Platinum');
    assert.deepEqual(nextTier(1200), { name: 'Gold', pointsToGo: 300 });
    assert.equal(nextTier(9000), null);
});

test('an order earns whole points at the current tier rate', () => {
    assert.equal(pointsEarned(0, 45.9), 45);
    assert.equal(pointsEarned(500, 45.9), 57);
    assert.equal(pointsEarned(3500, 10), 20);
});

test('the pass shows points, tier and Member number, and no phone', () => {
    const body = passBody({ number: 'HH000007', phone: '60123456789', points: 1234 }, { menuUrl: 'http://10.0.0.2:8003' });

    assert.equal(body.barcodeValue, 'HH000007');
    assert.equal(body.headerFields[0].value, '1,234');
    assert.equal(body.primaryFields[0].value, 'Silver');
    assert.equal(body.secondaryFields[1].value, '266 pts to Gold');
    assert.deepEqual(body.backFields, [{ label: 'Menu', value: 'http://10.0.0.2:8003' }]);
    assert.ok(!JSON.stringify(body).includes('123456789'));
});

test('phones follow the CDP rule', () => {
    assert.equal(malaysianMobile('012-345 6789'), '60123456789');
    assert.equal(malaysianMobile('+60 11 2345 6789'), '601123456789');
    assert.equal(malaysianMobile('03-1234 5678'), null);
    assert.equal(malaysianMobile(undefined), null);
});
