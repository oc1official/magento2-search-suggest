define(['jquery', 'Furman_SearchSuggest/js/logic'], function ($, logic) {
    'use strict';

    var LIST_ID = 'fss-listbox';
    var OPTION_PREFIX = 'fss-opt-';
    var POLL_MS = 250;

    return function (config) {
        var texts = config.texts;
        var cache = logic.createCache(50);
        var input = null;
        var panel = null;
        var live = null;
        var cssAdded = false;
        var debounceTimer = null;
        var pollTimer = null;
        var controller = null;
        var sequence = 0;
        var open = false;
        var shownPhrase = null;
        var options = [];
        var selected = -1;
        var disabled = false;
        var muted = [];

        function isOurs(target) {
            return Boolean(target && target.matches && target.matches(config.inputSelector));
        }

        function element(tag, className, text) {
            var node = document.createElement(tag);

            if (className) {
                node.className = className;
            }
            if (text !== undefined) {
                node.textContent = text;
            }

            return node;
        }

        function fill(template, value) {
            return String(template).replace('%1', function () {
                return String(value);
            });
        }

        // The native quick search stays, it just has nowhere to send requests.
        function muteWidget(field) {
            var instance = $(field).data('mage-quickSearch');

            if (instance && instance.options) {
                if (instance.options.url) {
                    instance.fssUrl = instance.options.url;
                    if (muted.indexOf(instance) === -1) {
                        muted.push(instance);
                    }
                }
                instance.options.url = '';
            }
        }

        // The endpoint refuses this visitor (403) or the module is off (404): give the native search back.
        function disable() {
            disabled = true;
            muted.forEach(function (instance) {
                instance.options.url = instance.fssUrl;
            });
            close();
        }

        function addCss() {
            var link;

            if (cssAdded) {
                return;
            }
            cssAdded = true;
            link = element('link');
            link.setAttribute('rel', 'stylesheet');
            link.setAttribute('href', config.cssUrl);
            document.head.appendChild(link);
        }

        function ensureLive() {
            if (!live) {
                live = element('div', 'fss-live');
                live.setAttribute('aria-live', 'polite');
                document.body.appendChild(live);
            }
        }

        function keepFocus(event) {
            event.preventDefault();
            event.stopPropagation();
        }

        // Colors from the configuration; an empty one keeps the stylesheet default.
        function applyColors() {
            var colors = config.colors || {};

            [
                ['--fss-accent', colors.accent],
                ['--fss-button-bg', colors.buttonBackground],
                ['--fss-button-text', colors.buttonText]
            ].forEach(function (pair) {
                if (pair[1]) {
                    panel.style.setProperty(pair[0], pair[1]);
                }
            });
        }

        function ensurePanel() {
            if (!panel) {
                panel = element('div', 'fss-panel');
                panel.style.position = 'fixed';
                panel.style.zIndex = '2147483000';
                applyColors();
                panel.addEventListener('pointerdown', keepFocus);
                panel.addEventListener('mousedown', keepFocus);
            }
        }

        function prepareField(field) {
            if (input && input !== field) {
                close();
            }
            input = field;
            // The stock template already has role="combobox", so never skip on it.
            field.setAttribute('role', 'combobox');
            field.setAttribute('aria-autocomplete', 'list');
            field.setAttribute('aria-haspopup', 'listbox');
            field.setAttribute('aria-expanded', open && options.length ? 'true' : 'false');
            ensureLive();
        }

        function cancelPending() {
            if (debounceTimer !== null) {
                clearTimeout(debounceTimer);
                debounceTimer = null;
            }
            if (controller) {
                controller.abort();
                controller = null;
            }
            sequence++;
        }

        function hide() {
            open = false;
            shownPhrase = null;
            options = [];
            selected = -1;
            if (pollTimer !== null) {
                clearTimeout(pollTimer);
                pollTimer = null;
            }
            if (panel && panel.parentNode) {
                panel.parentNode.removeChild(panel);
            }
            if (live) {
                live.textContent = '';
            }
            if (input) {
                input.setAttribute('aria-expanded', 'false');
                input.removeAttribute('aria-activedescendant');
                input.removeAttribute('aria-controls');
            }
        }

        function close() {
            cancelPending();
            hide();
        }

        function viewport() {
            var visual = window.visualViewport;

            if (visual) {
                return {
                    width: visual.width,
                    height: visual.height,
                    offsetLeft: visual.offsetLeft,
                    offsetTop: visual.offsetTop
                };
            }

            return { width: window.innerWidth, height: window.innerHeight, offsetLeft: 0, offsetTop: 0 };
        }

        function place() {
            var visible = !input.checkVisibility || input.checkVisibility({
                visibilityProperty: true,
                checkVisibilityCSS: true,
                opacityProperty: true,
                checkOpacity: true
            });
            var position = visible && input.form && logic.panelPosition(
                input.getBoundingClientRect(),
                input.form.getBoundingClientRect(),
                viewport()
            );

            if (!position) {
                return false;
            }
            panel.style.left = position.left + 'px';
            panel.style.top = position.top + 'px';
            panel.style.width = position.width + 'px';
            panel.style.maxHeight = position.maxHeight + 'px';

            return true;
        }

        function reposition() {
            if (open && !place()) {
                close();
            }
        }

        function poll() {
            pollTimer = setTimeout(function () {
                reposition();
                if (open) {
                    poll();
                }
            }, POLL_MS);
        }

        // The same fields as a native GET submit of the form.
        function allUrl() {
            var action = input.form.action;
            var pairs = [];

            Array.prototype.forEach.call(input.form.elements, function (field) {
                var type = String(field.type || '').toLowerCase();

                if (!field.name || field.disabled || /^(submit|button|image|reset|file)$/.test(type)) {
                    return;
                }
                if ((type === 'checkbox' || type === 'radio') && !field.checked) {
                    return;
                }
                pairs.push(encodeURIComponent(field.name) + '=' + encodeURIComponent(field.value));
            });

            return action + (action.indexOf('?') === -1 ? '?' : '&') + pairs.join('&');
        }

        function submitForm() {
            var form = input.form;

            if (form.requestSubmit) {
                form.requestSubmit();
            } else {
                form.submit();
            }
        }

        function addOption(list, className) {
            var option = element('li', className);

            option.setAttribute('role', 'option');
            option.setAttribute('id', OPTION_PREFIX + options.length);
            option.setAttribute('aria-selected', 'false');
            list.appendChild(option);

            return option;
        }

        function productImage(url) {
            var image;

            if (!url) {
                return element('span', 'fss-img');
            }
            image = element('img', 'fss-img');
            image.setAttribute('src', url);
            image.setAttribute('alt', '');

            return image;
        }

        // The only place where markup from the server is parsed.
        function productPrice(html) {
            var price = element('div', 'fss-price');

            price.innerHTML = html || '';
            Array.prototype.forEach.call(price.querySelectorAll('[id],[data-role]'), function (node) {
                node.removeAttribute('id');
                node.removeAttribute('data-role');
            });

            return price;
        }

        function addProduct(list, item, phrase) {
            var option = addOption(list, 'fss-item');
            var link = element('a', 'fss-link');
            var name = element('span', 'fss-name');
            var price = productPrice(item.price);
            var priceText = String(price.textContent || '').replace(/\s+/g, ' ').trim();
            var label = [String(item.name)];

            link.setAttribute('href', item.url);
            link.setAttribute('tabindex', '-1');
            logic.splitName(item.name, phrase).forEach(function (part) {
                name.appendChild(part.match
                    ? element('mark', '', part.text)
                    : document.createTextNode(part.text));
            });
            if (priceText) {
                label.push(priceText);
            }
            if (!item.available) {
                name.appendChild(element('span', 'fss-stock', texts.unavailable));
                label.push(texts.unavailable);
            }
            option.setAttribute('aria-label', label.join(', '));
            link.appendChild(productImage(item.image));
            link.appendChild(name);
            link.appendChild(price);
            option.appendChild(link);
            options.push({ node: option, url: item.url, all: false });
        }

        function addAll(list) {
            var option = addOption(list, 'fss-item fss-all');
            var link = element('a', 'fss-link', texts.all);

            link.setAttribute('href', allUrl());
            link.setAttribute('tabindex', '-1');
            link.addEventListener('click', function (event) {
                // Modified clicks keep the native behaviour of a link.
                if (event.button || event.ctrlKey || event.metaKey || event.shiftKey) {
                    return;
                }
                event.preventDefault();
                submitForm();
            });
            option.appendChild(link);
            options.push({ node: option, link: link, all: true });
        }

        function render(data, phrase) {
            var list = element('ul', 'fss-list');
            var items = data.items;

            hide();
            ensurePanel();
            panel.textContent = '';
            list.setAttribute('id', LIST_ID);
            list.setAttribute('role', 'listbox');
            list.setAttribute('aria-label', texts.listLabel);

            if (!items.length) {
                panel.appendChild(element('p', 'fss-note', fill(texts.none, phrase)));
            } else if (data.similar) {
                panel.appendChild(element('p', 'fss-note', fill(texts.similar, phrase)));
            }
            items.forEach(function (item) {
                addProduct(list, item, phrase);
            });
            if (items.length && !data.similar) {
                addAll(list);
            }
            panel.appendChild(list);

            if (!place()) {
                hide();
                return;
            }
            document.body.appendChild(panel);
            open = true;
            shownPhrase = phrase;
            input.setAttribute('aria-expanded', options.length ? 'true' : 'false');
            if (options.length) {
                input.setAttribute('aria-controls', LIST_ID);
            }
            if (!items.length) {
                live.textContent = fill(texts.none, phrase);
            } else if (data.similar) {
                live.textContent = fill(texts.similar, phrase) + ' ' + fill(texts.count, items.length);
            } else {
                live.textContent = fill(texts.count, items.length);
            }
            poll();
        }

        function isCurrent(phrase) {
            return logic.normalize(input.value) === phrase;
        }

        function request(phrase) {
            var id = ++sequence;
            var url = config.url + (config.url.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(phrase);

            controller = new AbortController();
            fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                redirect: 'error',
                credentials: 'same-origin',
                signal: controller.signal
            }).then(function (response) {
                if (response.status === 403 || response.status === 404) {
                    disable();
                }
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }

                return response.json();
            }).then(function (data) {
                if (id !== sequence) {
                    return;
                }
                controller = null;
                if (!data || data.error === true || !Array.isArray(data.items)) {
                    close();
                    return;
                }
                cache.set(phrase, data);
                if (isCurrent(phrase)) {
                    render(data, phrase);
                } else {
                    close();
                }
            }).catch(function () {
                if (id === sequence) {
                    close();
                }
            });
        }

        function search(phrase) {
            var cached;

            debounceTimer = null;
            if (!isCurrent(phrase)) {
                return;
            }
            cached = cache.get(phrase);
            if (cached) {
                render(cached, phrase);
            } else {
                request(phrase);
            }
        }

        function schedule() {
            var phrase = logic.normalize(input.value);

            cancelPending();
            if (open && phrase === shownPhrase) {
                options.forEach(function (option) {
                    if (option.all) {
                        option.link.setAttribute('href', allUrl());
                    }
                });
                return;
            }
            // Results of the previous phrase must not stay next to the new one.
            hide();
            if (phrase.length < config.minLength) {
                return;
            }
            debounceTimer = setTimeout(function () {
                search(phrase);
            }, config.delay);
        }

        function select(index) {
            selected = index;
            options.forEach(function (option, i) {
                option.node.setAttribute('aria-selected', i === index ? 'true' : 'false');
            });
            if (index === -1) {
                input.removeAttribute('aria-activedescendant');
                return;
            }
            input.setAttribute('aria-activedescendant', OPTION_PREFIX + index);
            if (options[index].node.scrollIntoView) {
                options[index].node.scrollIntoView({ block: 'nearest' });
            }
        }

        function onKeydown(event) {
            var key = event.key;

            if (event.target !== input || event.isComposing) {
                return;
            }
            if (!open) {
                // Drop the pending search; the theme still handles this Escape.
                if (key === 'Escape') {
                    cancelPending();
                }
                return;
            }
            if (key === 'ArrowDown' || key === 'ArrowUp') {
                keepFocus(event);
                select(logic.nextIndex(selected, key, options.length));
            } else if (key === 'Enter' && selected !== -1) {
                keepFocus(event);
                if (options[selected].all) {
                    submitForm();
                } else {
                    window.location.assign(options[selected].url);
                }
            } else if (key === 'Escape') {
                keepFocus(event);
                close();
            } else if (key === 'Tab') {
                close();
            }
        }

        function inPanel(node) {
            return Boolean(panel && node && panel.contains(node));
        }

        // A typing error in the setting must not raise an error on every focus on the page.
        try {
            document.createElement('input').matches(config.inputSelector);
        } catch (e) {
            return;
        }

        document.addEventListener('focusin', function (event) {
            if (disabled || !isOurs(event.target)) {
                return;
            }
            muteWidget(event.target);
            addCss();
            prepareField(event.target);
        }, true);

        document.addEventListener('input', function (event) {
            if (disabled || !isOurs(event.target)) {
                return;
            }
            muteWidget(event.target);
            addCss();
            prepareField(event.target);
            schedule();
        }, true);

        document.addEventListener('focusout', function (event) {
            var next = event.relatedTarget;

            if (!input || (event.target !== input && !inPanel(event.target))) {
                return;
            }
            if (next !== input && !inPanel(next)) {
                close();
            }
        });

        document.addEventListener('pointerdown', function (event) {
            if (input && event.target !== input && !inPanel(event.target)) {
                close();
            }
        });

        document.addEventListener('keydown', onKeydown, true);
        // The panel must not pop up after the form was sent or the page was left.
        document.addEventListener('submit', function (event) {
            if (input && event.target === input.form) {
                close();
            }
        }, true);
        window.addEventListener('pagehide', close);
        window.addEventListener('scroll', reposition, true);
        window.addEventListener('resize', reposition);
        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', reposition);
            window.visualViewport.addEventListener('scroll', reposition);
        }
    };
});
