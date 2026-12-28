define([], function () {
    'use strict';

    var LETTER_OR_DIGIT = /[\p{L}\p{N}]/u;

    function clamp(value, low, high) {
        return Math.min(Math.max(value, low), high);
    }

    function normalize(value) {
        var text = String(value || '')
            .replace(/[\u0000-\u001F\u007F-\u009F]+/g, ' ')
            .replace(/\s+/g, ' ')
            .trim()
            .toLowerCase();

        return Array.from(text).slice(0, 64).join('').trimEnd();
    }

    function createCache(max) {
        var limit = max === undefined ? 50 : max;
        var map = new Map();

        return {
            get: function (key) {
                if (!map.has(key)) {
                    return undefined;
                }
                var value = map.get(key);
                map.delete(key);
                map.set(key, value);

                return value;
            },
            set: function (key, value) {
                map.delete(key);
                map.set(key, value);

                while (map.size > limit) {
                    map.delete(map.keys().next().value);
                }
            }
        };
    }

    function splitName(name, phrase) {
        var text = String(name === null || name === undefined ? '' : name);
        var chars = Array.from(text);
        var lower = chars.map(function (c) { return c.toLowerCase(); });
        var words = normalize(phrase).split(' ').filter(Boolean);
        var marked = chars.map(function () { return false; });

        // Literal comparison of code points (no RegExp built from the phrase).
        words.forEach(function (word) {
            var target = Array.from(word);

            for (var i = 0; i + target.length <= chars.length; i++) {
                if (i > 0 && LETTER_OR_DIGIT.test(chars[i - 1])) {
                    continue; // only word starts
                }
                var hit = true;
                for (var j = 0; j < target.length && hit; j++) {
                    hit = lower[i + j] === target[j];
                }
                if (hit) {
                    for (var k = 0; k < target.length; k++) {
                        marked[i + k] = true; // overlapping matches merge here
                    }
                }
            }
        });

        var segments = [];
        var start = 0;
        for (var end = 1; end <= chars.length; end++) {
            if (end === chars.length || marked[end] !== marked[start]) {
                segments.push({ text: chars.slice(start, end).join(''), match: marked[start] });
                start = end;
            }
        }

        return segments.length ? segments : [{ text: text, match: false }];
    }

    function nextIndex(current, key, count) {
        if (count < 1) {
            return -1;
        }
        if (key === 'ArrowDown') {
            return current === -1 || current >= count - 1 ? 0 : current + 1;
        }
        if (key === 'ArrowUp') {
            return current === -1 || current === 0 ? count - 1 : current - 1;
        }

        return current;
    }

    function panelPosition(inputRect, formRect, viewport) {
        if (inputRect.width <= 0 || inputRect.bottom < viewport.offsetTop) {
            return null;
        }

        var top = inputRect.bottom;
        var maxHeight = Math.max(0, Math.floor(viewport.offsetTop + viewport.height - top));
        var width;
        var left;

        // Too little room to show even one suggestion.
        if (maxHeight < 44) {
            return null;
        }

        if (viewport.width <= 767) {
            width = Math.min(formRect.width, viewport.width);
            left = clamp(formRect.left, viewport.offsetLeft, viewport.offsetLeft + viewport.width - width);
        } else {
            width = Math.min(560, viewport.width - 20);
            left = clamp(
                inputRect.left,
                viewport.offsetLeft + 10,
                viewport.offsetLeft + viewport.width - 10 - width
            );
        }

        return { left: left, top: top, width: width, maxHeight: maxHeight };
    }

    return {
        normalize: normalize,
        createCache: createCache,
        splitName: splitName,
        nextIndex: nextIndex,
        panelPosition: panelPosition
    };
});
