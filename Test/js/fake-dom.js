'use strict';

// The smallest fake of the DOM elements and events used by suggest.js.

class FakeTarget {
    constructor() {
        this.listeners = [];
        this.parentNode = null;
    }

    addEventListener(type, fn, capture) {
        this.listeners.push({ type: type, fn: fn, capture: Boolean(capture) });
    }

    emit(event, capture) {
        this.listeners
            .filter((l) => l.type === event.type && (capture === undefined || l.capture === capture))
            .forEach((l) => l.fn(event));
    }

    dispatch(type, init) {
        const event = Object.assign({
            type: type,
            target: this,
            button: 0,
            defaultPrevented: false,
            propagationStopped: false,
            preventDefault() { this.defaultPrevented = true; },
            stopPropagation() { this.propagationStopped = true; }
        }, init);
        const path = [];

        for (let node = this; node; node = node.parentNode) {
            path.push(node);
        }
        const steps = path.slice().reverse().map((node) => [node, true])
            // With bubbles: false (like element scroll) only the target hears the bubble phase.
            .concat((event.bubbles === false ? [this] : path).map((node) => [node, false]));

        for (const [node, capture] of steps) {
            node.emit(event, capture);
            if (event.propagationStopped) {
                break;
            }
        }

        return event;
    }
}

class FakeText {
    constructor(text) {
        this.nodeType = 3;
        this.parentNode = null;
        this.textContent = String(text);
    }
}

class FakeElement extends FakeTarget {
    constructor(tag, doc) {
        super();
        this.nodeType = 1;
        this.tagName = tag.toUpperCase();
        this.doc = doc;
        this.childNodes = [];
        this.attributes = new Map();
        this.style = {
            custom: {},
            setProperty(name, value) { this.custom[name] = value; }
        };
        this.html = '';
        this.seeded = [];
        this.value = '';
        this.name = '';
        this.type = '';
        this.disabled = false;
        this.checked = false;
        this.rect = { left: 0, top: 0, right: 0, bottom: 0, width: 0, height: 0 };
    }

    setAttribute(name, value) { this.attributes.set(name, String(value)); }
    getAttribute(name) { return this.attributes.has(name) ? this.attributes.get(name) : null; }
    hasAttribute(name) { return this.attributes.has(name); }
    removeAttribute(name) { this.attributes.delete(name); }

    get id() { return this.getAttribute('id') || ''; }
    set id(value) { this.setAttribute('id', value); }
    get className() { return this.getAttribute('class') || ''; }
    set className(value) { this.setAttribute('class', value); }

    get classList() {
        const list = () => this.className.split(/\s+/).filter(Boolean);

        return {
            contains: (name) => list().includes(name),
            add: (name) => { this.className = list().filter((c) => c !== name).concat(name).join(' '); },
            remove: (name) => { this.className = list().filter((c) => c !== name).join(' '); }
        };
    }

    // Form controls in document order, as in HTMLFormElement.elements.
    get elements() {
        return this.childNodes
            .filter((c) => c.nodeType === 1)
            .reduce((all, c) => all.concat(
                ['INPUT', 'SELECT', 'TEXTAREA', 'BUTTON'].includes(c.tagName) ? [c] : [],
                c.elements
            ), []);
    }

    appendChild(child) {
        if (child.parentNode) {
            child.parentNode.removeChild(child);
        }
        child.parentNode = this;
        this.childNodes.push(child);

        return child;
    }

    removeChild(child) {
        this.childNodes.splice(this.childNodes.indexOf(child), 1);
        child.parentNode = null;

        return child;
    }

    contains(node) {
        for (let current = node; current; current = current.parentNode) {
            if (current === this) {
                return true;
            }
        }

        return false;
    }

    get textContent() {
        if (this.html) {
            return this.html.replace(/<[^>]*>/g, '');
        }

        return this.childNodes.map((c) => c.textContent).join('');
    }

    set textContent(value) {
        this.childNodes.forEach((c) => { c.parentNode = null; });
        this.childNodes = [];
        this.html = '';
        if (value !== '') {
            this.appendChild(new FakeText(value));
        }
    }

    get innerHTML() { return this.html; }

    set innerHTML(value) {
        this.textContent = '';
        this.html = String(value);
        this.seeded = this.doc.seeds.get(this.html) || [];
        this.doc.htmlWrites.push({ element: this, html: this.html });
    }

    // Only the result seeded by the test for '[id],[data-role]'.
    querySelectorAll(selector) {
        return selector === '[id],[data-role]' ? this.seeded : [];
    }

    matches(selector) {
        return selector.split(',').some((part) => {
            const s = part.trim();

            return s[0] === '#' ? this.id === s.slice(1) : this.classList.contains(s.slice(1));
        });
    }

    // All descendants (and this element) with the class, for assertions.
    byClass(name) {
        const found = this.classList.contains(name) ? [this] : [];

        return this.childNodes
            .filter((c) => c.nodeType === 1)
            .reduce((all, c) => all.concat(c.byClass(name)), found);
    }

    getBoundingClientRect() { return this.rect; }
}

class FakeDocument extends FakeTarget {
    constructor() {
        super();
        this.seeds = new Map();
        this.htmlWrites = [];
        this.documentElement = this.createElement('html');
        this.documentElement.parentNode = this;
        this.head = this.documentElement.appendChild(this.createElement('head'));
        this.body = this.documentElement.appendChild(this.createElement('body'));
    }

    createElement(tag) { return new FakeElement(tag, this); }
    createTextNode(text) { return new FakeText(text); }
}

module.exports = { FakeTarget: FakeTarget, FakeDocument: FakeDocument };
