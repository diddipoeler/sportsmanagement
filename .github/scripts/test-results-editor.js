'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.resolve(__dirname, '../../site/assets/js/results-editor.js'), 'utf8');

function makeForm(count) {
    const rows = Array.from({length: count}, () => ({checked: false, disabled: false}));
    const locked = {checked: false, disabled: true};
    const all = {checked: false, disabled: false, indeterminate: false, handlers: {},
        addEventListener(event, callback) { this.handlers[event] = callback; }};
    const form = {
        handlers: {},
        querySelector(selector) {
            assert.equal(selector, '[data-jsm-results-select-all]');
            return all;
        },
        querySelectorAll(selector) {
            assert.equal(selector, '.result-row-selector:not(:disabled)');
            return rows.filter(row => !row.disabled);
        },
        addEventListener(event, callback) { this.handlers[event] = callback; }
    };
    const field = (row) => ({
        disabled: row.disabled,
        closest(selector) {
            if (selector === '.result-edit-field') return this;
            if (selector === 'tr[data-match-id]') return {
                querySelector: () => row.disabled ? null : row
            };
            return null;
        }
    });
    return {form, rows, locked, all, field};
}

const a = makeForm(2), b = makeForm(1), none = makeForm(0);
let ready;
vm.runInNewContext(source, {
    document: {
        readyState: 'loading',
        addEventListener(event, callback) { assert.equal(event, 'DOMContentLoaded'); ready = callback; },
        querySelectorAll(selector) {
            assert.equal(selector, '[data-jsm-results-editor]');
            return [a.form, b.form, none.form];
        }
    }
});
assert.equal(typeof ready, 'function');
ready();
assert.equal(none.all.disabled, true);
a.form.handlers.input({target: a.field(a.rows[0])});
assert.equal(a.rows[0].checked, true);
assert.equal(a.all.indeterminate, true);
assert.equal(a.rows[1].checked, false);
assert.equal(b.rows[0].checked, false);
a.form.handlers.change({target: a.field(a.locked)});
assert.equal(a.locked.checked, false);
a.all.checked = true;
a.all.handlers.change();
assert.equal(a.rows.every(row => row.checked), true);
assert.equal(a.all.indeterminate, false);
assert.equal(b.rows[0].checked, false);
a.all.checked = false;
a.all.handlers.change();
assert.equal(a.rows.every(row => !row.checked), true);
b.form.handlers.change({target: b.field(b.rows[0])});
assert.equal(b.all.checked, true);
assert.equal(a.all.checked, false);
console.log('Native results editor selection and scoping passed.');
