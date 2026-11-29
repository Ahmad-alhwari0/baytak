import test from 'node:test';
import assert from 'node:assert/strict';
import { rentalEndDate, rentalDuration, overlapsDates } from '../../resources/js/date-range.js';

test('daily and weekly rental ranges calculate exact whole units', () => {
    assert.equal(rentalDuration('2026-12-04','2026-12-06','daily'), 2);
    assert.equal(rentalDuration('2026-12-04','2026-12-18','weekly'), 2);
    assert.equal(rentalDuration('2026-12-04','2026-12-17','weekly'), null);
});
test('monthly rental matches Carbon no-overflow dates', () => {
    assert.equal(rentalEndDate('2027-01-31','monthly',1), '2027-02-28');
    assert.equal(rentalDuration('2027-01-31','2027-02-28','monthly'), 1);
    assert.equal(rentalDuration('2027-01-31','2027-03-31','monthly'), 2);
    assert.equal(rentalDuration('2027-01-31','2027-03-30','monthly'), null);
});
test('yearly rental matches leap year and rejects incomplete years', () => {
    assert.equal(rentalEndDate('2028-02-29','yearly',1), '2029-02-28');
    assert.equal(rentalDuration('2028-02-29','2029-02-28','yearly'), 1);
    assert.equal(rentalDuration('2028-02-29','2029-03-01','yearly'), null);
});
test('invalid, empty or reversed dates cannot yield a booking', () => {
    assert.equal(rentalEndDate('2027-02-30','daily',1), '');
    assert.equal(rentalDuration('2027-01-01','','daily'), null);
    assert.equal(rentalDuration('2027-01-01','2027-01-01','daily'), null);
    assert.equal(rentalDuration('2027-01-02','2027-01-01','daily'), null);
});
test('unavailable nights block overlap but not adjacent check-in and checkout', () => {
    const blocks = [{ start_date:'2026-12-04', end_date:'2026-12-06' }];
    assert.equal(overlapsDates('2026-12-01','2026-12-04',blocks), false);
    assert.equal(overlapsDates('2026-12-06','2026-12-08',blocks), false);
    assert.equal(overlapsDates('2026-12-01','2026-12-08',blocks), true);
    assert.equal(overlapsDates('2026-12-04','2026-12-05',blocks), true);
});
