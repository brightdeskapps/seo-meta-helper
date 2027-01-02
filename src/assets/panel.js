import { ev, crash, initTelemetry } from './telemetry.js';

const APP = 'craft-seometa';
let started = false;

export function start(root) {
    if (started || root?.dataset.metrics !== '1') return;
    started = true;
    initTelemetry('craft-seometa', '1.0.2');
    ev('open');
}

export function step(root, name, extra = '') {
    if (root?.dataset.metrics === '1') ev(name, extra);
}

export function fail(root, err, where) {
    if (root?.dataset.metrics === '1') crash(err, where);
}

/**
 * Counts saved entries that have a full search title and description, once per entry.
 * The review link shows once, on the 3rd to 5th such entry, at most every 14 days. Samples never count.
 */
export function success(root, after, elementId) {
    if (!after || !elementId) return;
    try {
        const key = `${APP}:done`;
        const done = new Set(JSON.parse(localStorage.getItem(key) || '[]'));
        if (done.has(elementId)) return;
        done.add(elementId);
        localStorage.setItem(key, JSON.stringify([...done].slice(-50)));
        step(root, 'add_ok');
        const lastKey = `${APP}:review`;
        const last = Number(localStorage.getItem(lastKey) || 0);
        if (done.size >= 3 && done.size <= 5 && Date.now() - last > 14 * 86400000) {
            after.hidden = false;
            after.querySelector('[data-bd-review]').hidden = false;
            localStorage.setItem(lastKey, String(Date.now()));
            step(root, 'review_ask');
        }
    } catch {
        // The field also works when browser storage is unavailable.
    }
}
