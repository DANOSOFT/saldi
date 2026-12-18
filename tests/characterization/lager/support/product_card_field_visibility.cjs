// 20261216 CL/MMR SST-1136 Runs the Tilpas visning panel's own script (lager/productCardIncludes/fieldVisibility.php) against a small fake card.
// stdin: {script, rows: [{key, stockOnly}], present: [section keys the card has], storage: {key: value}, changes: [{key, checked}]}
// stdout: {checked: {key: true|false|'disabled'}, shown: [sections shown on the card], hidden: [sections hidden on the card], storage}
const fs = require('node:fs');
const vm = require('node:vm');
const { script, rows, present, storage: initial, changes } = JSON.parse(fs.readFileSync(0, 'utf8'));

const storage = { ...initial };
const localStorage = {
    getItem(key) { return Object.hasOwn(storage, key) ? storage[key] : null; },
    setItem(key, value) { storage[key] = String(value); },
    removeItem(key) { delete storage[key]; },
};
const classList = () => {
    const set = new Set();
    return {
        set,
        add(name) { set.add(name); },
        remove(name) { set.delete(name); },
        contains(name) { return set.has(name); },
        toggle(name, force) {
            const on = force === undefined ? !set.has(name) : Boolean(force);
            if (on) { set.add(name); } else { set.delete(name); }
            return on;
        },
    };
};
const element = (extra = {}) => {
    const attributes = {};
    return {
        classList: classList(),
        style: {},
        title: '',
        attributes,
        setAttribute(name, value) { attributes[name] = String(value); },
        getAttribute(name) { return Object.hasOwn(attributes, name) ? attributes[name] : null; },
        hasAttribute(name) { return Object.hasOwn(attributes, name); },
        addEventListener(type, fn) { (this.listeners[type] = this.listeners[type] || []).push(fn); },
        listeners: {},
        appendChild() {},
        contains() { return false; },
        getBoundingClientRect() { return { bottom: 0 }; },
        ...extra,
    };
};

// One card box per section the item has, and one panel row per section the panel lists.
const sections = Object.fromEntries(present.map((key) => [key, element()]));
const boxes = rows.map((row) => {
    const label = element();
    label.setAttribute('data-row', row.key);
    if (row.stockOnly) { label.setAttribute('data-stock-only', '1'); }
    label.span = element();
    const box = element({ checked: true, disabled: false, closest() { return label; } });
    box.setAttribute('data-section', row.key);
    return box;
});
const panel = element({
    querySelectorAll(selector) {
        if (selector !== 'input[data-section]') { throw new Error('unexpected panel selector ' + selector); }
        return boxes;
    },
    querySelector(selector) {
        const match = selector.match(/^label\[data-row='([^']+)'\] span$/);
        if (!match) { throw new Error('unexpected panel selector ' + selector); }
        const box = boxes.find((b) => b.getAttribute('data-section') === match[1]);
        return box ? box.closest().span : null;
    },
});
const toggle = element();
const document = {
    getElementById(id) { return { pcVisPanel: panel, pcVisToggle: toggle }[id] || null; },
    querySelectorAll(selector) {
        const match = selector.match(/^#(\w+), \.(\w+)$/);
        if (!match) { throw new Error('unexpected document selector ' + selector); }
        return sections[match[1]] ? [sections[match[1]]] : [];
    },
    createElement() { return element({ remove() {} }); },
    addEventListener() {},
};

vm.runInNewContext(script, { document, localStorage, JSON, Object, Array }, { timeout: 1000 });
for (const change of changes || []) {
    const box = boxes.find((b) => b.getAttribute('data-section') === change.key);
    box.checked = change.checked;
    box.listeners.change.forEach((fn) => fn());
}

const checked = {};
boxes.forEach((box) => {
    checked[box.getAttribute('data-section')] = box.disabled ? 'disabled' : box.checked;
});
const shown = present.filter((key) => !sections[key].classList.contains('pcVisHidden'));
const hidden = present.filter((key) => sections[key].classList.contains('pcVisHidden'));
process.stdout.write(JSON.stringify({ checked, shown, hidden, storage }));
