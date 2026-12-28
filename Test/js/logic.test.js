'use strict';

const { test } = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');

const source = fs.readFileSync(
    path.join(__dirname, '..', '..', 'view', 'frontend', 'web', 'js', 'logic.js'),
    'utf8'
);

let api;
new Function('define', source)((deps, factory) => {
    api = factory();
});

const { normalize, createCache, splitName, nextIndex, panelPosition } = api;

const desktop = { width: 1200, height: 800, offsetLeft: 0, offsetTop: 0 };
const mobile = { width: 375, height: 700, offsetLeft: 0, offsetTop: 0 };

// Keyboard navigation over suggestion items wraps around and ignores other keys.
test('nextIndex moves down and wraps from last to first', () => {
    assert.strictEqual(nextIndex(-1, 'ArrowDown', 3), 0);
    assert.strictEqual(nextIndex(0, 'ArrowDown', 3), 1);
    assert.strictEqual(nextIndex(1, 'ArrowDown', 3), 2);
    assert.strictEqual(nextIndex(2, 'ArrowDown', 3), 0);
});

test('nextIndex moves up and wraps from first to last', () => {
    assert.strictEqual(nextIndex(-1, 'ArrowUp', 3), 2);
    assert.strictEqual(nextIndex(0, 'ArrowUp', 3), 2);
    assert.strictEqual(nextIndex(2, 'ArrowUp', 3), 1);
});

test('nextIndex returns -1 for empty lists and keeps index on other keys', () => {
    assert.strictEqual(nextIndex(-1, 'ArrowDown', 0), -1);
    assert.strictEqual(nextIndex(0, 'ArrowUp', 0), -1);
    assert.strictEqual(nextIndex(1, 'Enter', 3), 1);
});

// Highlighted segments mark whole-word prefixes; text always reproduces the name.
test('splitName highlights a word prefix and keeps the original casing', () => {
    assert.deepStrictEqual(splitName('Shirt Nike', 'nik'), [
        { text: 'Shirt ', match: false },
        { text: 'Nik', match: true },
        { text: 'e', match: false }
    ]);
});

test('splitName ignores occurrences that do not start a word', () => {
    assert.deepStrictEqual(splitName('Anikiko nike', 'ni'), [
        { text: 'Anikiko ', match: false },
        { text: 'ni', match: true },
        { text: 'ke', match: false }
    ]);
});

test('splitName merges overlapping matches and matches non-ASCII letters case-insensitively', () => {
    assert.deepStrictEqual(splitName('abc', 'ab abc'), [{ text: 'abc', match: true }]);
    assert.deepStrictEqual(splitName('Ślimak', 'śli'), [
        { text: 'Śli', match: true },
        { text: 'mak', match: false }
    ]);
});

test('splitName treats the phrase literally and returns one plain segment for an empty phrase', () => {
    assert.deepStrictEqual(splitName('xc .c', '.c'), [
        { text: 'xc ', match: false },
        { text: '.c', match: true }
    ]);
    assert.deepStrictEqual(splitName('Nike', ''), [{ text: 'Nike', match: false }]);
    assert.deepStrictEqual(splitName('Nike', '   '), [{ text: 'Nike', match: false }]);
});

// The suggestion panel is placed under the input and stays inside the visual viewport.
test('panelPosition places the desktop panel under the input', () => {
    const input = { left: 100, bottom: 300, width: 300 };
    const form = { left: 0, width: 1000 };
    assert.deepStrictEqual(panelPosition(input, form, desktop), {
        left: 100,
        top: 300,
        width: 560,
        maxHeight: 500
    });
});

test('panelPosition keeps the desktop panel inside the right edge', () => {
    const input = { left: 900, bottom: 300, width: 300 };
    const form = { left: 0, width: 1000 };
    const pos = panelPosition(input, form, desktop);
    assert.strictEqual(pos.left, 630);
    assert.strictEqual(pos.left + pos.width <= desktop.width - 10, true);
});

test('panelPosition uses the form width on small screens', () => {
    const input = { left: 20, bottom: 200, width: 300 };
    const form = { left: 20, width: 500 };
    assert.deepStrictEqual(panelPosition(input, form, mobile), {
        left: 0,
        top: 200,
        width: 375,
        maxHeight: 500
    });
});

test('panelPosition respects visual viewport offsets and returns null when hidden', () => {
    const vv = { width: 1200, height: 800, offsetLeft: 0, offsetTop: 50 };
    assert.strictEqual(panelPosition({ left: 100, bottom: 300, width: 300 }, { left: 0, width: 1000 }, vv).maxHeight, 550);
    assert.strictEqual(panelPosition({ left: 100, bottom: 900, width: 300 }, { left: 0, width: 1000 }, desktop), null);
    assert.strictEqual(panelPosition({ left: 100, bottom: 300, width: 0 }, { left: 0, width: 1000 }, desktop), null);
    assert.strictEqual(panelPosition({ left: 100, bottom: 40, width: 300 }, { left: 0, width: 1000 }, vv), null);
});

test('panelPosition needs at least 44 px below the field', () => {
    const form = { left: 0, width: 1000 };

    assert.strictEqual(panelPosition({ left: 100, bottom: 757, width: 300 }, form, desktop), null);
    assert.strictEqual(panelPosition({ left: 100, bottom: 756, width: 300 }, form, desktop).maxHeight, 44);
});

test('normalize trims, lowers and cuts by characters, not bytes', () => {
    assert.strictEqual(normalize('  ŻÓŁTY \u0000  Smar '), 'żółty smar');
    assert.strictEqual(normalize('ż'.repeat(70)), 'ż'.repeat(64));
    assert.strictEqual(normalize(null), '');
});

test('createCache drops the least recently used phrase', () => {
    const cache = createCache(2);

    cache.set('a', 1);
    cache.set('b', 2);
    cache.get('a');
    cache.set('c', 3);
    assert.strictEqual(cache.get('b'), undefined);
    assert.strictEqual(cache.get('a'), 1);
    assert.strictEqual(cache.get('c'), 3);
});
