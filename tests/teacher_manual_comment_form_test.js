const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../admin/settingTeacherManualComment.php'), 'utf8');
const scriptStart = source.lastIndexOf('<script>') + '<script>'.length;
// A Teacher-only login must have the same result-type choices as an administrator.
const script = source.slice(scriptStart, source.indexOf('</script>', scriptStart))
    .replace(/<\?php[\s\S]*?\?>/g, 'false');
const typeSelect = source.match(/<select[^>]*id="resultType"[^>]*>([\s\S]*?)<\/select>/)[1];
const types = [...typeSelect.matchAll(/<option value="([^"]+)"/g)].map(match => match[1]);
assert.deepEqual(types, ['termly', 'midterm', 'cummulative']);

const elements = new Map();
const handlers = [];
const requests = [];
const document = {};
const windowEvents = {};
const window = { addEventListener(event, handler) { windowEvents[event] = handler; } };
const autosave = fs.readFileSync(path.join(__dirname, '../assets/js/manual-comment-autosave.js'), 'utf8');
function element(selector) {
    if (!elements.has(selector)) {
        elements.set(selector, {
            value: ['#session', '#term', '#staffid', '#class', '#classsection'].includes(selector) ? '0' : '',
            properties: {},
            content: '',
            val(value) { if (value === undefined) return this.value; this.value = value; return this; },
            prop(name, value) { this.properties[name] = value; return this; },
            html(value) { this.content = value; return this; },
            text(value) { this.content = value; return this; },
            find() { return { each() {} }; },
            data(name) { return name === 'id' ? '2' : undefined; },
            on(event, target, handler) {
                handlers.push(typeof target === 'function'
                    ? { event, target: selector, handler: target }
                    : { event, target, handler });
                return this;
            },
            click() { return this; },
        });
    }
    return elements.get(selector);
}
function $(selector) {
    return typeof selector === 'object' && selector !== document ? selector : element(selector);
}
$.ajax = request => requests.push(request);
element('#resultType').val('termly');
vm.runInNewContext(autosave + '\n' + script, { $, document, window });
function trigger(event, target, context) {
    const handler = handlers.find(item => item.event === event && item.target === target);
    assert.ok(handler, `Missing ${event} handler for ${target}`);
    handler.handler.call(context);
}
function change(target, value) {
    element(target).val(value);
    trigger('change', target);
}

assert.equal(element('#resultType').properties.disabled, true);
change('#session', '12');
assert.equal(element('#resultType').properties.disabled, true, 'A term is required.');
change('#term', '1st');
assert.equal(element('#resultType').properties.disabled, false, 'Teachers must be able to change the type.');
change('#staffid', '11');
change('#class', '4');
change('#classsection', '8');

for (const type of types) {
    change('#resultType', type);
    assert.match(element('#tbl_data').content, /Please Filter/, 'Changing type must clear the previous student list.');
    trigger('click', '#getstud');
    const load = requests.at(-1);
    assert.match(load.url, /view-studentmanualcomment\.php$/);
    assert.equal(load.data.resultType, type);
    assert.equal(load.data.RemarkType, 'teacher');
    assert.equal(load.data.staffid, '11');
    load.success('<table>Student comments</table>');
    assert.equal(element('#tbl_data').content, '<table>Student comments</table>');

    const textarea = { data: () => '101', val: () => `${type} comment` };
    trigger('input', '.britishfield', textarea);
    const save = requests.at(-1);
    assert.match(save.url, /updateStudentmancomment\.php$/);
    assert.equal(save.data.resultType, type);
    assert.equal(save.data.term, type === 'cummulative' ? '3rd' : '1st');
    assert.equal(save.data.extcomment, `${type} comment`);
    assert.equal(save.dataType, 'json');
    save.success({ ok: true });
}

assert.equal(element('#term').properties.disabled, true, 'Cumulative uses the report card third-term context.');
assert.equal(element('#cumulativeCommentHint').properties.hidden, false);
change('#resultType', 'midterm');
assert.equal(element('#term').properties.disabled, false, 'Returning to Mid-term must unlock term selection.');
change('#term', '2nd');
assert.equal(element('#resultType').val(), 'midterm');
change('#session', '0');
assert.equal(element('#resultType').properties.disabled, true);
assert.equal(element('#resultType').val(), 'termly');
assert.equal(element('#cumulativeCommentHint').properties.hidden, true);

change('#session', '12');
change('#term', '1st');
trigger('click', '#getstud');
const staleLoad = requests.at(-1);
change('#term', '2nd');
staleLoad.success('<table>Stale term</table>');
assert.match(element('#tbl_data').content, /Please Filter/, 'A response for an old filter must not restore its rows.');
trigger('click', '#getstud');
requests.at(-1).success('<table>Current term</table>');

const field = { data: () => '101', value: 'First', val() { return this.value; } };
trigger('input', '.britishfield', field);
const first = requests.at(-1);
field.value = 'Second';
trigger('input', '.britishfield', field);
field.value = "It’s better & Nguyễn did well. 🎉\nKeep going!";
trigger('input', '.britishfield', field);
assert.equal(requests.at(-1), first, 'Do not send a second write before the first is acknowledged.');
let blockedUnload = false;
windowEvents.beforeunload({ preventDefault() { blockedUnload = true; } });
assert.equal(blockedUnload, true, 'Warn before losing pending comments.');
change('#term', '3rd');
first.success({ ok: true });
const latest = requests.at(-1);
assert.equal(latest.data.extcomment, field.value);
assert.equal(latest.data.term, '2nd', 'Queued text must save against its original term.');
latest.error({ responseJSON: { message: 'Write failed.' } });
assert.equal(element('#manualCommentStatus').content, 'Write failed.');
assert.equal(element('#retryManualCommentSave').properties.hidden, false);
trigger('click', '#retryManualCommentSave');
assert.equal(requests.at(-1).data.extcomment, field.value);
requests.at(-1).success({ ok: true });
assert.equal(element('#manualCommentStatus').content, 'Comments saved.');
assert.equal(element('#retryManualCommentSave').properties.hidden, true);

elements.clear();
handlers.length = 0;
requests.length = 0;
const headSource = fs.readFileSync(path.join(__dirname, '../admin/schoolHeadManualComment.php'), 'utf8');
const headScript = headSource.slice(headSource.lastIndexOf('<script>') + '<script>'.length, headSource.lastIndexOf('</script>'))
    .replace(/<\?php[\s\S]*?\?>/g, 'false');
element('#class').val('4');
element('#classsection').val('2');
element('#session').val('12');
element('#term').val('1st');
element('#resultType').val('midterm');
vm.runInNewContext(autosave + '\n' + headScript, { $, document, window });
trigger('click', '#getstud');
requests.at(-1).success('<table>School head comments</table>');
trigger('input', '.britishfield', field);
const headSave = requests.at(-1);
assert.equal(headSave.data.RemarkType, 'SchoolHead');
assert.equal(headSave.data.staffid, 0);
assert.equal(headSave.data.resultType, 'midterm');
assert.equal(headSave.data.extcomment, field.value);
headSave.success({ ok: true });

console.log('Manual comment form tests passed (teacher and school head, save ordering, filter scope, retry).');
