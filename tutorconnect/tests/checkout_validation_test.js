'use strict';

const assert = require('assert');
const cc = require('../public/assets/js/checkout.js');

let passed = 0;
let failed = 0;

function check(label, fn) {
    try {
        fn();
        passed++;
        console.log(`[PASS] ${label}`);
    } catch (err) {
        failed++;
        console.error(`[FAIL] ${label}: ${err.message}`);
    }
}

console.log('=== TutorConnect Shared Checkout JS Validation Tests ===');

check('validateName rejects empty, 1-char, and >60-char values; accepts 2..60 chars', () => {
    assert.notStrictEqual(cc.validateName(''), '');
    assert.notStrictEqual(cc.validateName('   '), '');
    assert.notStrictEqual(cc.validateName('A'), '');
    assert.notStrictEqual(cc.validateName('A'.repeat(61)), '');
    assert.strictEqual(cc.validateName('Al'), '');
    assert.strictEqual(cc.validateName('A'.repeat(60)), '');
    assert.strictEqual(cc.validateName('Noyon Rahman'), '');
});

check('formatCardNumber groups digits in 4s up to 19 digits', () => {
    assert.strictEqual(cc.formatCardNumber('4242424242424242'), '4242 4242 4242 4242');
    assert.strictEqual(cc.formatCardNumber('4242abc4242'), '4242 4242');
    assert.strictEqual(cc.digitsOnly(cc.formatCardNumber('1'.repeat(25))).length, 19);
});

check('validateNumber enforces 13-19 digits and Luhn checksum', () => {
    assert.notStrictEqual(cc.validateNumber(''), '');
    assert.notStrictEqual(cc.validateNumber('4242 4242 4242'), ''); // 12 digits
    assert.notStrictEqual(cc.validateNumber('4242 4242 4242 4241'), ''); // bad Luhn
    assert.strictEqual(cc.validateNumber('4242 4242 4242 4242'), ''); // 16-digit valid Luhn
    assert.strictEqual(cc.validateNumber('3782 8224 6310 005'), ''); // 15-digit Amex Luhn
    assert.strictEqual(cc.validateNumber('4000 0000 0000 6'), ''); // 13-digit valid Luhn
    assert.strictEqual(cc.validateNumber('1234 5678 9012 3456 785'), ''); // 19-digit valid Luhn
});

check('formatExpiry auto-inserts slash and respects deleting', () => {
    assert.strictEqual(cc.formatExpiry('5', false), '05/');
    assert.strictEqual(cc.formatExpiry('12', false), '12/');
    assert.strictEqual(cc.formatExpiry('12', true), '12');
    assert.strictEqual(cc.formatExpiry('1229', false), '12/29');
});

check('validateExpiry enforces MM/YY and future-or-current month', () => {
    const fixedNow = new Date(2026, 11, 10); // Dec 2026
    assert.notStrictEqual(cc.validateExpiry('', fixedNow), '');
    assert.notStrictEqual(cc.validateExpiry('12', fixedNow), '');
    assert.notStrictEqual(cc.validateExpiry('00/28', fixedNow), '');
    assert.notStrictEqual(cc.validateExpiry('13/28', fixedNow), '');
    assert.notStrictEqual(cc.validateExpiry('11/26', fixedNow), ''); // past month
    assert.notStrictEqual(cc.validateExpiry('01/20', fixedNow), ''); // past year
    assert.strictEqual(cc.validateExpiry('12/26', fixedNow), ''); // current month ok
    assert.strictEqual(cc.validateExpiry('01/27', fixedNow), ''); // future month ok
    assert.notStrictEqual(cc.validateExpiry('01/50', fixedNow), ''); // > 20y
});

check('formatCvc & validateCvc accept strictly 3 or 4 digits', () => {
    assert.strictEqual(cc.formatCvc('12a345'), '1234');
    assert.notStrictEqual(cc.validateCvc(''), '');
    assert.notStrictEqual(cc.validateCvc('12'), '');
    assert.strictEqual(cc.validateCvc('123'), '');
    assert.strictEqual(cc.validateCvc('1234'), '');
});

check('validateWalletNumber handles +88, spaces/dashes, 11-digit BD mobile, and 12-digit Rocket only', () => {
    assert.notStrictEqual(cc.validateWalletNumber('bkash', ''), '');
    assert.notStrictEqual(cc.validateWalletNumber('bkash', '01212345678'), '');
    assert.notStrictEqual(cc.validateWalletNumber('bkash', '017123456789'), '');
    assert.strictEqual(cc.validateWalletNumber('bkash', '+88 01712-345789'), '');
    assert.strictEqual(cc.validateWalletNumber('upay', '01911223344'), '');
    assert.strictEqual(cc.validateWalletNumber('rocket', '018123456789'), '');
    assert.notStrictEqual(cc.validateWalletNumber('rocket', '0181234567890'), '');
});

console.log(`\nSummary: ${passed} passed, ${failed} failed`);
process.exit(failed > 0 ? 1 : 0);
