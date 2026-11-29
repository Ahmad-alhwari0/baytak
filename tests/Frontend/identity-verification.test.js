import test from 'node:test';
import assert from 'node:assert/strict';
import { needsIdentityDocuments } from '../../resources/js/identity-verification.js';

test('owners with missing, rejected, expired or revoked identity can submit documents', () => {
    assert.equal(needsIdentityDocuments(null), true);
    for (const status of ['rejected', 'expired', 'revoked']) {
        assert.equal(needsIdentityDocuments({ status }), true);
    }
});

test('pending review and a current approved identity do not require another upload', () => {
    for (const status of ['pending', 'under_review', 'approved']) {
        assert.equal(needsIdentityDocuments({ status }), false);
    }
});

test('approval expires after the document expiry date in Jordan', () => {
    const record = { status: 'approved', document_expires_at: '2026-11-30T00:00:00.000Z' };
    assert.equal(needsIdentityDocuments(record, new Date('2026-11-30T20:59:59Z')), false);
    assert.equal(needsIdentityDocuments(record, new Date('2026-11-30T21:00:00Z')), true);
});
