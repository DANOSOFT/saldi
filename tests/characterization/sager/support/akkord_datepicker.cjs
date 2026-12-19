// 20261218 CL/MMR SST-953 Run the Sager page's datepicker script against the fields one page has.
// stdin: {"script": "...", "fields": {"#id": "value", ...}}; stdout: the datepicker setups and the date highlighting.
const fs = require('node:fs');
const vm = require('node:vm');
const { script, fields } = JSON.parse(fs.readFileSync(0, 'utf8'));
const pickers = {};
const document = {};
const element = (selector) => ({
    length: Object.hasOwn(fields, selector) ? 1 : 0,
    // jQuery's val() on an empty selection gives undefined
    val() { return Object.hasOwn(fields, selector) ? fields[selector] : undefined; },
    datepicker(options) {
        if (Object.hasOwn(fields, selector) && typeof options === 'object') pickers[selector] = options;
        return this;
    },
    submit() {},
});
const $ = (selector) => {
    if (selector === document) return { ready(fn) { fn(); } };
    return element(String(selector).trim());
};
vm.runInNewContext(script, { $, document }, { timeout: 1000 });
const result = { pickers: Object.keys(pickers).sort(), highlighted: {} };
const from = pickers['#akkordfraSoeg'];
if (from) {
    for (const day of ['2026/11/02', '2026/11/03', '2026/11/04']) {
        result.highlighted[day] = from.beforeShowDay(new Date(day))[1] === 'event';
    }
    result.minDate = from.minDate;
    result.maxDate = from.maxDate;
}
process.stdout.write(JSON.stringify(result));
