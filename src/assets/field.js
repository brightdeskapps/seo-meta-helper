import { fail, start, step, success } from './panel.js';

const TITLE_PX = 600;
const DESCRIPTION_CHARS = 160;
let canvas;

function width(text, font) {
    canvas ??= document.createElement('canvas');
    const ctx = canvas.getContext('2d');
    ctx.font = font;
    return Math.round(ctx.measureText(text).width);
}

/** Cuts text to fit a pixel width, the way result pages shorten long titles. */
function fit(text, px, font) {
    if (width(text, font) <= px) return text;
    let lo = 0;
    let hi = text.length;
    while (lo < hi) {
        const mid = Math.ceil((lo + hi) / 2);
        if (width(text.slice(0, mid) + ' …', font) <= px) lo = mid; else hi = mid - 1;
    }
    return text.slice(0, lo).replace(/\s+\S*$/, '') + ' …';
}

function fill(template, values) {
    return template.replace(/\{(\w+)\}/g, (_, k) => values[k] ?? '');
}

function bind(root) {
    if (root.dataset.bound) return;
    root.dataset.bound = '1';
    start(root);
    const sample = root.dataset.isSample === '1';
    const d = root.dataset;
    const title = root.querySelector('[data-seo-title]');
    const description = root.querySelector('[data-seo-description]');
    const noindex = root.querySelector('[data-seo-noindex]');
    const pTitle = root.querySelector('[data-seo-preview-title]');
    const pDesc = root.querySelector('[data-seo-preview-description]');
    const pNoindex = root.querySelector('[data-seo-preview-noindex]');
    const titleCount = root.querySelector('[data-seo-title-count]');
    const descCount = root.querySelector('[data-seo-description-count]');
    const entryTitleInput = sample ? null : document.querySelector('#title');
    const after = root.querySelector('[data-bd-after]');
    let edited = false;

    function entryTitle() {
        return (entryTitleInput?.value ?? d.entryTitle ?? '').trim();
    }

    function render() {
        let t = title.value.trim() || entryTitle();
        const suffix = d.suffix || '';
        if (t && suffix && !t.endsWith(suffix.trim())) t += suffix;
        const desc = description.value.trim() || d.fallbackDescription || '';
        const font = '20px Arial, sans-serif';
        const px = width(t, font);
        pTitle.textContent = t ? fit(t, TITLE_PX, font) : '';
        pDesc.textContent = desc.length > DESCRIPTION_CHARS ? desc.slice(0, DESCRIPTION_CHARS - 1).replace(/\s+\S*$/, '') + ' …' : desc;
        titleCount.textContent = fill(d.msgChars, { n: t.length, px, max: TITLE_PX }) + (px > TITLE_PX ? ' ' + d.msgWide : '');
        titleCount.classList.toggle('bd-seo-warn', px > TITLE_PX);
        descCount.textContent = fill(d.msgCharsOnly, { n: desc.length, max: DESCRIPTION_CHARS }) + (desc.length > DESCRIPTION_CHARS ? ' ' + d.msgLong : '');
        descCount.classList.toggle('bd-seo-warn', desc.length > DESCRIPTION_CHARS);
        if (pNoindex) pNoindex.hidden = !noindex?.checked;
    }

    function typed() {
        render();
        if (!edited) {
            edited = true;
            step(root, sample ? 'sample_edit' : 'preview_edit');
        }
    }

    title.addEventListener('input', typed);
    description.addEventListener('input', typed);
    noindex?.addEventListener('change', render);
    entryTitleInput?.addEventListener('input', render);
    render();

    if (!sample && d.elementId && title.value.trim() && description.value.trim()) {
        success(root, after, d.elementId);
    }

    const check = root.querySelector('[data-seo-check]');
    if (check) {
        const status = root.querySelector('[data-seo-status]');
        const table = root.querySelector('[data-seo-table]');
        check.addEventListener('click', async () => {
            check.disabled = true;
            status.textContent = d.msgChecking;
            table.hidden = true;
            step(root, 'check_run');
            try {
                const res = await Craft.sendActionRequest('POST', 'seo-meta-helper/check/tags', {
                    data: { elementId: d.elementId, siteId: d.siteId },
                });
                const data = res.data;
                status.textContent = data.message;
                if (data.ok) {
                    const body = table.querySelector('tbody');
                    body.replaceChildren(...data.rows.map((r) => {
                        const tr = document.createElement('tr');
                        const label = { ok: d.msgOk, none: d.msgNone, missing: d.msgMissing, duplicate: d.msgDuplicate }[r.state];
                        for (const text of [r.tag, String(r.count), label]) {
                            const td = document.createElement('td');
                            td.textContent = text;
                            tr.append(td);
                        }
                        tr.className = `bd-state-${r.state}`;
                        return tr;
                    }));
                    table.hidden = false;
                    step(root, data.duplicates ? 'check_dupes' : 'check_clean');
                }
            } catch (err) {
                status.textContent = d.msgFailed;
                fail(root, err, 'check');
            } finally {
                check.disabled = false;
            }
        });
    }
}

function bindOnboarding(box) {
    if (box.dataset.bound) return;
    box.dataset.bound = '1';
    const buttons = box.querySelectorAll('.bd-sample-pick [data-sample]');
    buttons.forEach((btn) => btn.addEventListener('click', () => {
        buttons.forEach((b) => {
            b.classList.toggle('active', b === btn);
            b.setAttribute('aria-pressed', b === btn ? 'true' : 'false');
        });
        box.querySelectorAll('[data-sample-body]').forEach((el) => { el.hidden = el.dataset.sampleBody !== btn.dataset.sample; });
        step(box.querySelector('[data-bd-seo]'), 'sample_pick', '&k=' + btn.dataset.sample);
    }));
    box.querySelector('[data-sample-skip]')?.addEventListener('click', () => {
        box.querySelectorAll('[data-sample-body]').forEach((el) => { el.hidden = true; });
        step(box.querySelector('[data-bd-seo]'), 'sample_skip');
        document.querySelector('#titleSuffix')?.focus();
    });
}

function scan() {
    document.querySelectorAll('[data-bd-seo]').forEach((root) => {
        try { bind(root); } catch (err) { fail(root, err, 'bind'); }
    });
    document.querySelectorAll('[data-bd-onboard]').forEach(bindOnboarding);
}

scan();
new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
