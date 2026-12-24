// Regression coverage for the native administrator club address preview.
'use strict';

const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');
const code = fs.readFileSync(path.join(__dirname, '../../admin/assets/js/club-address-summary.js'), 'utf8');

for (const [parts, expected] of [
    [{country: 'DEU'}, ''],
    [{country: 'DEU', zipcode: '10115'}, '10115, DEU'],
    [{country: 'DEU', location: 'Berlin'}, 'Berlin, DEU'],
    [{address: 'Hauptstraße 1'}, 'Hauptstraße 1'],
    [{address: '  ', location: ' ', country: 'DEU'}, ''],
    [{address: 'Main Street 4', zipcode: '12345', location: 'Exampletown', country: 'DEU'},
        'Main Street 4, 12345 Exampletown, DEU']
]) {
    const values = {jform_geocomplete: {value: 'old'}};
    for (const [key, value] of Object.entries(parts)) {
        values['jform_' + key] = {value};
    }
    const context = {
        window: {},
        document: {getElementById: key => values[key], readyState: 'complete'}
    };
    vm.runInNewContext(code, context);
    assert.equal(values.jform_geocomplete.value, expected);
    assert.equal(context.window.getlatlonopenstreet(), true);
}

console.log('Native club address summary: six regression cases passed.');
