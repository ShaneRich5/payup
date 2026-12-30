import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeSentry, redactShareTokens } from '../../resources/js/lib/sentry.ts';

test('redacts bearer links across error, navigation, request and span payloads', () => {
    const payload = {
        request: { url: 'https://payup.example/pay/private-token?source=email' },
        exception: { values: [{ value: 'Failed /preview/secret-token' }] },
        breadcrumbs: [{ data: { from: '/pay/old-token', to: '/bills' } }],
        spans: [{ description: 'POST /pay/another-token/report-paid' }],
        transaction: '/preview/transaction-token',
        count: 2,
    };
    const result = redactShareTokens(payload);
    assert.equal(result.request.url, 'https://payup.example/pay/[redacted]?source=email');
    assert.equal(result.exception.values[0].value, 'Failed /preview/[redacted]');
    assert.equal(result.breadcrumbs[0].data.from, '/pay/[redacted]');
    assert.equal(result.spans[0].description, 'POST /pay/[redacted]/report-paid');
    assert.equal(result.transaction, '/preview/[redacted]');
    assert.equal(result.breadcrumbs[0].data.to, '/bills');
    assert.equal(result.count, 2);
    assert.equal(payload.transaction, '/preview/transaction-token');
});

test('does nothing when rendered on the server, where there is no window', () => {
    assert.equal(typeof window, 'undefined');
    assert.doesNotThrow(() => initializeSentry());
});
