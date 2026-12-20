'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.resolve(__dirname, '../../site/assets/js/matchreport-ui.js'), 'utf8');

function run(reducedMotion, readyState) {
    const calls = [];
    let onReady;
    const player = () => ({animate: (_, options) => calls.push(options.delay)});
    const roots = [
        {dataset: {jsmPlaygroundFadeDelay: '100'}, querySelectorAll: () => [player(), player(), {}]},
        {dataset: {jsmPlaygroundFadeDelay: '200'}, querySelectorAll: () => [player(), {animate() { throw new Error('Unsupported'); }}, player()]}
    ];
    vm.runInNewContext(source, {
        document: {
            readyState,
            querySelectorAll: (selector) => {
                assert.equal(selector, '[data-jsm-playground-fade-delay]');
                return roots;
            },
            addEventListener: (event, callback) => {
                assert.equal(event, 'DOMContentLoaded');
                onReady = callback;
            }
        },
        window: {matchMedia: () => ({matches: reducedMotion})}
    });
    if (readyState === 'loading') {
        assert.deepEqual(calls, []);
        onReady();
    }
    return calls;
}

assert.deepEqual(run(false, 'complete'), [100, 200, 200, 600]);
assert.deepEqual(run(false, 'loading'), [100, 200, 200, 600]);
assert.deepEqual(run(true, 'complete'), []);
console.log('Scoped match report animation passed.');
