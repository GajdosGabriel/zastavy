import test from 'node:test';
import assert from 'node:assert/strict';
import { contactAfterLookup } from '../src/models/customerLookup.js';

const typed = { name: 'Jana', email: 'jana@example.test', phone: '0900 000 000' };
const stored = { name: 'Peter', email: 'peter@example.test', phone: '0911 111 111' };

test('registry lookup keeps the contact the visitor typed', () => {
    assert.deepEqual(contactAfterLookup(typed, {}, false), typed);
    assert.deepEqual(contactAfterLookup({}, {}, false), { name: '', email: '', phone: '' });
});

test('database match fills its own contact', () => {
    assert.deepEqual(contactAfterLookup(typed, stored, true), stored);
    assert.deepEqual(contactAfterLookup(typed, { name: 'Peter', email: null }, true), { name: 'Peter', email: '', phone: '' });
});

test('contact filled from the database does not move to another company', () => {
    assert.deepEqual(contactAfterLookup(stored, {}, false, stored), { name: '', email: '', phone: '' });
    assert.deepEqual(contactAfterLookup({ ...stored, phone: '0922 222 222' }, {}, false, stored), { name: '', email: '', phone: '0922 222 222' });
});
