'use strict';

const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const { FakeTarget, FakeDocument } = require('./fake-dom');

const dir = path.join(__dirname, '../../view/frontend/web/js');
const read = (name) => fs.readFileSync(path.join(dir, name), 'utf8');

let logic;
new Function('define', read('logic.js'))((deps, factory) => { logic = factory(); });

const flush = () => new Promise((resolve) => setImmediate(resolve));

function product(extra) {
    return Object.assign({
        name: 'Desk lamp',
        url: 'https://shop.test/lamp.html',
        image: 'https://shop.test/lamp.jpg',
        price: '<span class="price">10 zł</span>',
        available: true
    }, extra);
}

function setup(configExtra) {
    const document = new FakeDocument();
    const window = new FakeTarget();
    const timers = new Map();
    const calls = [];
    const widgets = new Map();
    const assigned = [];
    let now = 0;
    let nextId = 0;

    window.visualViewport = Object.assign(new FakeTarget(), { width: 1200, height: 800, offsetLeft: 0, offsetTop: 0 });
    window.location = { assign: (url) => assigned.push(url) };

    const form = document.body.appendChild(document.createElement('form'));
    form.action = 'https://shop.test/catalogsearch/result/';
    form.rect = { left: 100, top: 0, right: 500, bottom: 50, width: 400, height: 50 };
    form.submitted = 0;
    form.requestSubmit = () => { form.submitted++; };

    const input = form.appendChild(document.createElement('input'));
    input.id = 'search';
    input.name = 'q';
    input.form = form;
    input.rect = { left: 100, top: 10, right: 500, bottom: 40, width: 400, height: 30 };

    const fakeSetTimeout = (fn, ms) => {
        timers.set(++nextId, { fn: fn, at: now + ms });
        return nextId;
    };
    const fakeClearTimeout = (id) => { timers.delete(id); };
    const tick = (ms) => {
        const end = now + ms;

        for (;;) {
            const due = [...timers].filter(([, t]) => t.at <= end).sort((a, b) => a[1].at - b[1].at)[0];
            if (!due) {
                break;
            }
            timers.delete(due[0]);
            now = due[1].at;
            due[1].fn();
        }
        now = end;
    };
    const fakeFetch = (url, options) => new Promise((resolve, reject) => {
        calls.push({ url: url, options: options, resolve: resolve, reject: reject });
    });
    const $ = (node) => ({ data: (key) => (key === 'mage-quickSearch' ? widgets.get(node) : undefined) });

    let factory;
    new Function('define', 'window', 'document', 'fetch', 'setTimeout', 'clearTimeout', read('suggest.js'))(
        (deps, build) => { factory = build($, logic); },
        window, document, fakeFetch, fakeSetTimeout, fakeClearTimeout
    );
    factory(Object.assign({
        url: '/searchsuggest/ajax/index',
        inputSelector: '#search, #search_mobile',
        minLength: 3,
        delay: 200,
        cssUrl: '/static/suggest.css',
        texts: {
            all: 'All results',
            similar: 'Similar to %1',
            none: 'Nothing for %1',
            unavailable: 'Unavailable',
            count: 'Products: %1',
            listLabel: 'Suggestions'
        }
    }, configExtra));

    const panel = () => document.body.byClass('fss-panel')[0];
    const type = (value, field = input) => {
        field.value = value;
        field.dispatch('input');
    };
    const respond = async (index, body, status = 200) => {
        calls[index].resolve({ ok: status === 200, status: status, json: () => Promise.resolve(body) });
        await flush();
    };
    const show = async (value, items = [product()], similar = false) => {
        input.dispatch('focusin');
        type(value);
        tick(200);
        await respond(calls.length - 1, { q: value, similar: similar, items: items });
    };
    const key = (name) => input.dispatch('keydown', { key: name });

    return {
        document, window, form, input, calls, widgets, assigned, tick, panel, type, respond, show, key
    };
}

test('debounce, short phrase and request headers', () => {
    const s = setup({ url: '/suggest?store=1' });

    s.type('la');
    s.tick(500);
    assert.strictEqual(s.calls.length, 0);
    s.type('lam');
    s.tick(199);
    s.type('  Lamp  & ');
    s.tick(199);
    assert.strictEqual(s.calls.length, 0);
    s.tick(1);
    assert.strictEqual(s.calls.length, 1);
    assert.strictEqual(s.calls[0].url, '/suggest?store=1&q=lamp%20%26');

    const options = s.calls[0].options;
    assert.deepStrictEqual(options.headers, { 'X-Requested-With': 'XMLHttpRequest' });
    assert.strictEqual(options.redirect, 'error');
    assert.strictEqual(options.credentials, 'same-origin');
    assert.strictEqual(options.signal.aborted, false);
});

test('new input aborts, late response is ignored, cache is reused', async () => {
    const s = setup();

    s.type('lamp');
    s.tick(200);
    s.type('desk');
    assert.strictEqual(s.calls[0].options.signal.aborted, true);
    s.tick(200);
    await s.respond(1, { items: [product({ name: 'Desk' })] });
    await s.respond(0, { items: [product({ name: 'Lamp' })] });
    assert.strictEqual(s.panel().byClass('fss-name')[0].textContent, 'Desk');

    s.type('de');
    assert.strictEqual(s.panel(), undefined);
    s.type('desk');
    s.tick(200);
    assert.strictEqual(s.calls.length, 2);
    assert.ok(s.panel());
});

test('results never stay for another phrase or appear after the value changed', async () => {
    const s = setup();

    await s.show('lamp');
    s.type('lamps');
    assert.strictEqual(s.panel(), undefined);
    s.tick(200);
    s.input.value = 'other';
    await s.respond(1, { items: [product()] });
    assert.strictEqual(s.panel(), undefined);
});

test('errors close silently and are not cached', async () => {
    const s = setup();
    const failures = [
        (i) => s.respond(i, {}, 500),
        (i) => s.respond(i, {}, 429),
        (i) => s.respond(i, { error: true, items: [] }),
        async (i) => {
            s.calls[i].resolve({ ok: true, json: () => Promise.reject(new SyntaxError('bad')) });
            await flush();
        },
        async (i) => {
            s.calls[i].reject(new TypeError('network'));
            await flush();
        }
    ];

    for (let i = 0; i < failures.length; i++) {
        s.type('x');
        s.type('lamp');
        s.tick(200);
        assert.strictEqual(s.calls.length, i + 1);
        await failures[i](i);
        assert.strictEqual(s.panel(), undefined);
    }
    assert.strictEqual(s.form.submitted, 0);
});

test('one fixed panel in body, follows the field and closes when it is hidden', async () => {
    const s = setup();

    await s.show('lamp');
    const panel = s.panel();
    assert.strictEqual(panel.parentNode, s.document.body);
    assert.strictEqual(panel.style.position, 'fixed');
    assert.strictEqual(panel.style.zIndex, '2147483000');
    assert.strictEqual(panel.style.left, '100px');
    assert.strictEqual(panel.style.top, '40px');
    assert.strictEqual(panel.style.width, '560px');
    assert.strictEqual(panel.style.maxHeight, '760px');

    const moves = [
        [s.window, 'scroll'], [s.window, 'resize'],
        [s.window.visualViewport, 'resize'], [s.window.visualViewport, 'scroll']
    ];
    moves.forEach(([target, type], i) => {
        s.input.rect = Object.assign({}, s.input.rect, { bottom: 50 + i });
        target.dispatch(type);
        assert.strictEqual(panel.style.top, (50 + i) + 'px');
    });

    s.input.rect = Object.assign({}, s.input.rect, { width: 0 });
    s.tick(250);
    assert.strictEqual(s.panel(), undefined);
});

test('scroll of an inner container, which does not bubble, moves the panel', async () => {
    const s = setup();
    const container = s.document.body.appendChild(s.document.createElement('div'));
    s.document.parentNode = s.window;

    await s.show('lamp');
    s.input.rect = Object.assign({}, s.input.rect, { bottom: 70 });
    container.dispatch('scroll', { bubbles: false });
    assert.strictEqual(s.panel().style.top, '70px');
});

test('combobox, listbox, option labels and live region', async () => {
    const s = setup();

    await s.show('lamp', [product(), product({ name: 'Floor lamp', available: false, image: '' })]);
    assert.strictEqual(s.input.getAttribute('role'), 'combobox');
    assert.strictEqual(s.input.getAttribute('aria-autocomplete'), 'list');
    assert.strictEqual(s.input.getAttribute('aria-expanded'), 'true');
    assert.strictEqual(s.input.getAttribute('aria-controls'), 'fss-listbox');
    assert.strictEqual(s.input.getAttribute('aria-activedescendant'), null);

    const list = s.panel().byClass('fss-list')[0];
    assert.strictEqual(list.id, 'fss-listbox');
    assert.strictEqual(list.getAttribute('role'), 'listbox');
    assert.strictEqual(list.getAttribute('aria-label'), 'Suggestions');

    const options = s.panel().byClass('fss-item');
    assert.deepStrictEqual(options.map((o) => o.id), ['fss-opt-0', 'fss-opt-1', 'fss-opt-2']);
    assert.strictEqual(options[0].getAttribute('aria-label'), 'Desk lamp, 10 zł');
    assert.strictEqual(options[1].getAttribute('aria-label'), 'Floor lamp, 10 zł, Unavailable');
    assert.strictEqual(options[1].byClass('fss-img')[0].tagName, 'SPAN');
    assert.strictEqual(options[1].byClass('fss-stock')[0].parentNode, options[1].byClass('fss-name')[0]);

    const live = s.document.body.byClass('fss-live')[0];
    assert.strictEqual(live.parentNode, s.document.body);
    assert.strictEqual(live.getAttribute('aria-live'), 'polite');
    assert.strictEqual(live.textContent, 'Products: 2');
});

test('arrows select, Enter opens, Home and End stay native', async () => {
    const s = setup();

    await s.show('lamp');
    let event = s.key('Enter');
    assert.strictEqual(event.defaultPrevented, false);
    assert.strictEqual(event.propagationStopped, false);
    for (const name of ['Home', 'End']) {
        assert.strictEqual(s.key(name).defaultPrevented, false);
    }

    event = s.key('ArrowUp');
    assert.ok(event.defaultPrevented && event.propagationStopped);
    assert.strictEqual(s.input.getAttribute('aria-activedescendant'), 'fss-opt-1');
    s.key('ArrowDown');
    assert.strictEqual(s.input.getAttribute('aria-activedescendant'), 'fss-opt-0');
    assert.strictEqual(s.panel().byClass('fss-item')[0].getAttribute('aria-selected'), 'true');
    assert.strictEqual(s.panel().byClass('fss-item')[1].getAttribute('aria-selected'), 'false');

    event = s.key('Enter');
    assert.ok(event.defaultPrevented && event.propagationStopped);
    assert.deepStrictEqual(s.assigned, ['https://shop.test/lamp.html']);
    s.key('ArrowDown');
    s.key('Enter');
    assert.strictEqual(s.form.submitted, 1);
});

test('Escape and Tab close, closed panel leaves keys alone', async () => {
    const s = setup();

    await s.show('lamp');
    let event = s.key('Escape');
    assert.ok(event.defaultPrevented && event.propagationStopped);
    assert.strictEqual(s.panel(), undefined);
    assert.strictEqual(s.input.getAttribute('aria-expanded'), 'false');
    for (const name of ['ArrowDown', 'ArrowUp', 'Enter', 'Escape']) {
        event = s.key(name);
        assert.strictEqual(event.defaultPrevented, false);
        assert.strictEqual(event.propagationStopped, false);
    }

    await s.show('lamps');
    event = s.key('Tab');
    assert.strictEqual(event.defaultPrevented, false);
    assert.strictEqual(s.panel(), undefined);
});

test('outside focus and pointer close, panel keeps the focus', async () => {
    const s = setup();

    await s.show('lamp');
    for (const type of ['pointerdown', 'mousedown']) {
        const event = s.panel().byClass('fss-link')[0].dispatch(type);
        assert.ok(event.defaultPrevented && event.propagationStopped);
    }
    assert.ok(s.panel());
    s.document.body.dispatch('pointerdown');
    assert.strictEqual(s.panel(), undefined);

    await s.show('lamps');
    s.input.dispatch('focusout', { relatedTarget: null });
    assert.strictEqual(s.panel(), undefined);
});

test('plain product links and the "all results" option', async () => {
    const s = setup();

    await s.show('Lamp ');
    const links = s.panel().byClass('fss-link');
    assert.strictEqual(links[0].getAttribute('href'), 'https://shop.test/lamp.html');
    assert.strictEqual(links[1].textContent, 'All results');
    assert.strictEqual(links[1].getAttribute('href'), 'https://shop.test/catalogsearch/result/?q=Lamp%20');
    for (const init of [{ ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { button: 1 }]) {
        assert.strictEqual(links[1].dispatch('click', init).defaultPrevented, false);
    }
    assert.strictEqual(links[0].dispatch('click').defaultPrevented, false);
    assert.strictEqual(s.form.submitted, 0);
    assert.strictEqual(links[1].dispatch('click').defaultPrevented, true);
    assert.strictEqual(s.form.submitted, 1);
});

test('similar and empty results have a note and no "all" option', async () => {
    const s = setup();

    await s.show('lamp', [product()], true);
    assert.strictEqual(s.panel().byClass('fss-note')[0].textContent, 'Similar to lamp');
    assert.strictEqual(s.panel().byClass('fss-all').length, 0);

    await s.show('none $&', []);
    assert.strictEqual(s.panel().byClass('fss-note')[0].textContent, 'Nothing for none $&');
    assert.strictEqual(s.panel().byClass('fss-item').length, 0);
});

test('widget created after the module gets an empty url; CSS added once', () => {
    const s = setup();
    const widget = { options: { url: '/search/ajax/suggest', minSearchLength: 3 } };

    s.input.dispatch('focusin');
    s.widgets.set(s.input, widget);
    s.type('a');
    assert.deepStrictEqual(widget.options, { url: '', minSearchLength: 3 });

    widget.options.url = '/again';
    s.input.dispatch('focusin');
    assert.strictEqual(widget.options.url, '');
    assert.strictEqual(s.document.head.childNodes.length, 1);
    assert.strictEqual(s.document.head.childNodes[0].getAttribute('href'), '/static/suggest.css');
});

test('name with <img> stays text; id and data-role are removed from the price', async () => {
    const s = setup();
    const price = '<span id="p1" data-role="priceBox">5 zł</span>';
    const node = s.document.createElement('span');
    node.setAttribute('id', 'p1');
    node.setAttribute('data-role', 'priceBox');
    s.document.seeds.set(price, [node]);
    const name = 'Lamp <img src=x onerror=alert(1)>';

    await s.show('lamp', [product({ name: name, price: price })]);
    assert.strictEqual(s.panel().byClass('fss-name')[0].textContent, name);
    assert.strictEqual(node.hasAttribute('id'), false);
    assert.strictEqual(node.hasAttribute('data-role'), false);
    assert.deepStrictEqual(s.document.htmlWrites.map((w) => [w.element.className, w.html]), [['fss-price', price]]);
    assert.strictEqual(s.panel().byClass('fss-link')[0].getAttribute('href'), 'https://shop.test/lamp.html');
});

test('styles are added once, also when typing starts without focusin', () => {
    const s = setup();
    const count = () => s.document.head.childNodes.filter((n) => n.getAttribute('href') === '/static/suggest.css').length;

    s.type('la');
    assert.strictEqual(count(), 1);
    s.input.dispatch('focusin');
    assert.strictEqual(count(), 1);
});

test('the stock combobox attributes of the field are replaced', () => {
    const s = setup();

    s.input.setAttribute('role', 'combobox');
    s.input.setAttribute('aria-autocomplete', 'both');
    s.input.dispatch('focusin');
    assert.strictEqual(s.input.getAttribute('aria-autocomplete'), 'list');
    assert.strictEqual(s.input.getAttribute('aria-haspopup'), 'listbox');
    assert.strictEqual(s.input.getAttribute('aria-controls'), null);
});

test('403 or 404 switches the module off and gives the native search back', async () => {
    for (const status of [403, 404]) {
        const s = setup();
        const widget = { options: { url: '/search/ajax/suggest' } };

        s.widgets.set(s.input, widget);
        s.input.dispatch('focusin');
        s.type('lamp');
        s.tick(200);
        assert.strictEqual(widget.options.url, '');
        await s.respond(0, {}, status);
        assert.strictEqual(widget.options.url, '/search/ajax/suggest');

        s.input.dispatch('focusin');
        s.type('lamps');
        s.tick(500);
        assert.strictEqual(widget.options.url, '/search/ajax/suggest');
        assert.strictEqual(s.calls.length, 1);
        assert.strictEqual(s.panel(), undefined);
    }
});

test('form submit and pagehide drop the pending search and close the panel', async () => {
    const leave = [
        (s) => s.form.dispatch('submit'),
        (s) => s.window.dispatch('pagehide')
    ];

    for (const go of leave) {
        const s = setup();

        await s.show('lamp');
        go(s);
        assert.strictEqual(s.panel(), undefined);

        s.type('lamps');
        s.tick(200);
        go(s);
        assert.strictEqual(s.calls[1].options.signal.aborted, true);
        await s.respond(1, { items: [product()] });
        assert.strictEqual(s.panel(), undefined);

        s.type('table');
        go(s);
        s.tick(500);
        assert.strictEqual(s.calls.length, 2);
    }
});

test('Escape without a panel cancels the pending search and stays native', async () => {
    const s = setup();

    s.input.dispatch('focusin');
    s.type('lamp');
    let event = s.key('Escape');
    assert.strictEqual(event.defaultPrevented, false);
    assert.strictEqual(event.propagationStopped, false);
    s.tick(500);
    assert.strictEqual(s.calls.length, 0);

    s.type('lamps');
    s.tick(200);
    event = s.key('Escape');
    assert.strictEqual(event.defaultPrevented, false);
    assert.strictEqual(s.calls[0].options.signal.aborted, true);
    await s.respond(0, { items: [product()] });
    assert.strictEqual(s.panel(), undefined);
});

test('an invisible field closes the panel and does not open one', async () => {
    const s = setup();
    let visible = true;
    let asked;
    s.input.checkVisibility = (options) => {
        asked = options;
        return visible;
    };

    await s.show('lamp');
    assert.ok(s.panel());
    assert.deepStrictEqual(asked, {
        visibilityProperty: true,
        checkVisibilityCSS: true,
        opacityProperty: true,
        checkOpacity: true
    });
    visible = false;
    s.tick(250);
    assert.strictEqual(s.panel(), undefined);
    await s.show('lamps');
    assert.strictEqual(s.panel(), undefined);
});

test('aria-controls only with an open list, links are out of the tab order', async () => {
    const s = setup();

    await s.show('lamp');
    assert.strictEqual(s.input.getAttribute('aria-haspopup'), 'listbox');
    assert.strictEqual(s.input.getAttribute('aria-controls'), 'fss-listbox');
    assert.deepStrictEqual(s.panel().byClass('fss-link').map((l) => l.getAttribute('tabindex')), ['-1', '-1']);
    s.key('Escape');
    assert.strictEqual(s.input.getAttribute('aria-controls'), null);

    await s.show('none', []);
    assert.strictEqual(s.input.getAttribute('aria-controls'), null);
});

test('the live region announces empty and similar results', async () => {
    const s = setup();
    const live = () => s.document.body.byClass('fss-live')[0].textContent;

    await s.show('none', []);
    assert.strictEqual(live(), 'Nothing for none');
    await s.show('lamp', [product()], true);
    assert.strictEqual(live(), 'Similar to lamp Products: 1');
});

test('the "all results" link carries the same fields as the form', async () => {
    const s = setup();
    const field = (name, value, extra) => {
        const node = s.form.appendChild(s.document.createElement('input'));
        Object.assign(node, { name: name, value: value }, extra);
    };

    s.form.action = 'https://shop.test/result/?a=1';
    field('cat', '5 & 6', { type: 'hidden' });
    field('off', 'x', { disabled: true });
    field('', 'x');
    for (const type of ['submit', 'button', 'image', 'reset', 'file']) {
        field('skip', 'x', { type: type });
    }
    field('unchecked', 'x', { type: 'checkbox' });
    field('radio', 'x', { type: 'radio' });
    field('on', '1', { type: 'checkbox', checked: true });

    await s.show('lamp');
    assert.strictEqual(
        s.panel().byClass('fss-link')[1].getAttribute('href'),
        'https://shop.test/result/?a=1&q=lamp&cat=5%20%26%206&on=1'
    );
});

test('configured colors become CSS variables of the panel', async () => {
    const s = setup({ colors: { accent: '#112233', buttonBackground: '#445566', buttonText: '#778899' } });

    await s.show('lamp');
    assert.deepStrictEqual(s.panel().style.custom, {
        '--fss-accent': '#112233',
        '--fss-button-bg': '#445566',
        '--fss-button-text': '#778899'
    });
});

test('empty colors set no CSS variable, only the configured one is set', async () => {
    const empty = setup({ colors: { accent: '', buttonBackground: '', buttonText: '' } });
    const one = setup({ colors: { accent: '', buttonBackground: '#445566', buttonText: '' } });

    await empty.show('lamp');
    await one.show('lamp');
    assert.deepStrictEqual(empty.panel().style.custom, {});
    assert.deepStrictEqual(one.panel().style.custom, { '--fss-button-bg': '#445566' });
});

test('a configuration without colors still shows the panel', async () => {
    const s = setup();

    await s.show('lamp');
    assert.deepStrictEqual(s.panel().style.custom, {});
});

test('an invalid selector switches the module off without errors', () => {
    const proto = Object.getPrototypeOf(new FakeDocument().createElement('input'));
    const original = proto.matches;

    proto.matches = () => { throw new SyntaxError('not a valid selector'); };
    try {
        const s = setup({ inputSelector: 'form[' });

        s.input.dispatch('focusin');
        s.type('lamp');
        s.tick(500);
        assert.strictEqual(s.calls.length, 0);
        assert.strictEqual(s.input.getAttribute('role') || '', '');
    } finally {
        proto.matches = original;
    }
});
