// BrightDesk in-app data + crash reports (owner 20 Dec 2026). COPY this file into each web-based product as telemetry.js.
// Sends anonymous step counts to https://brightdeskapps.com/ev, which keeps a daily count and forwards to PostHog.
// Sent: app id, version, step, a random number made fresh per panel session (never saved), and for crashes the error
// type + our own file:line. NEVER the error message, user content, names, account or device IDs. Each step at most once per session.
// Usage: import { initTelemetry, ev } from "./telemetry.js"; initTelemetry("express-mindmap", "1.0.7"); ev("open");
// The app id must be on the allow-list in atlassian/site/build_worker.py and the product's privacy section must mention it.
let base = "";
const sent = new Set();
export function initTelemetry(app, version) {
    const session = Array.from(crypto.getRandomValues(new Uint8Array(8)), b => b.toString(16).padStart(2, "0")).join("");
    base = `https://brightdeskapps.com/ev?a=${encodeURIComponent(app)}&v=${encodeURIComponent(version)}&s=${session}&e=`;
    window.addEventListener("error", e => crash(e.error));
    window.addEventListener("unhandledrejection", e => crash(e.reason));
}
export function crashCode(err) {
    const name = (err && err.name) || "Error";
    const at = ((err && err.stack) || "").split("\n").map(l => l.match(/([\w.-]+\.js):(\d+)/)).find(Boolean);
    return name + (at ? ":" + at[1] + ":" + at[2] : "");
}
export function crash(err, where = "") {
    ev("crash", "&c=" + encodeURIComponent((where ? where + ":" : "") + crashCode(err)));
}
export function ev(step, extra = "") {
    if (!base || sent.has(step + extra)) return;
    sent.add(step + extra);
    try { fetch(base + step + extra, { method: "POST", mode: "no-cors", credentials: "omit", referrerPolicy: "no-referrer", keepalive: true }).catch(() => {}); } catch (e) { /* counts are optional */ }
}
