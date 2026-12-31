import test from 'node:test';
import assert from 'node:assert/strict';
import { setupScanner } from '../public/scan.mjs';

function element() {
    const listeners = new Map();
    return {
        disabled: false, hidden: false, textContent: '', value: '', files: [],
        srcObject: null, muted: false, playsInline: false,
        addEventListener(name, fn) { listeners.set(name, fn); },
        removeEventListener(name, fn) { if (listeners.get(name) === fn) listeners.delete(name); },
        async fire(name, event = {}) { return listeners.get(name)?.({currentTarget: this, target: this, ...event}); },
        async play() {}, pause() {},
    };
}

function fixture({ detection = [], rejectPermission = false } = {}) {
    const bitmapState = {closed: false};
    const status = element(), video = element(), start = element(), stop = element();
    const photo = element(), choose = element();
    const tracks = [{stopped: false, stop() { this.stopped = true; }}];
    const listeners = new Map(), docListeners = new Map(), frames = new Map(), redirects = [];
    let frameSequence = 0, permissionCalls = 0;
    const panel = {
        querySelector(selector) {
            return ({'[role=status]': status, video, '[data-scan-start]': start, '[data-scan-stop]': stop})[selector] ?? null;
        },
        querySelectorAll() { return [photo, choose]; },
    };
    const mediaDevices = {async getUserMedia() {
        permissionCalls++;
        if (rejectPermission) throw new Error('permission denied');
        return {getTracks: () => tracks};
    }};
    class Detector {
        constructor() {}
        async detect() {
            if (typeof detection === 'function') return detection();
            return detection;
        }
    }
    const window = {
        navigator: {mediaDevices},
        addEventListener(name, fn) { listeners.set(name, fn); },
        removeEventListener(name) { listeners.delete(name); },
    };
    const document = {
        hidden: false,
        addEventListener(name, fn) { docListeners.set(name, fn); },
        removeEventListener(name) { docListeners.delete(name); },
    };
    const cleanup = setupScanner(panel, {action: '/index.php'}, {
        window, document, BarcodeDetector: Detector,
        createImageBitmap: async () => ({close() { bitmapState.closed = true; }}),
        requestAnimationFrame(fn) { const id = ++frameSequence; frames.set(id, fn); return id; },
        cancelAnimationFrame(id) { frames.delete(id); },
        navigate(url) { redirects.push(url); },
        baseUrl: 'https://verif.example.test',
    });
    return {status, video, start, stop, photo, choose, tracks, listeners, docListeners, frames, redirects, cleanup,
        permissionCalls: () => permissionCalls, bitmapState};
}

test('camera permission is requested only after click and a valid QR stops all tracks', async () => {
    const f = fixture({detection: [{rawValue: 'https://verif.example.test/index.php?code=ABC123'}]});
    assert.equal(f.permissionCalls(), 0);
    await f.start.fire('click');
    assert.equal(f.permissionCalls(), 1);
    assert.equal(f.tracks[0].stopped, true);
    assert.equal(f.video.srcObject, null);
    assert.deepEqual(f.redirects, ['https://verif.example.test/index.php?code=ABC123']);
    assert.match(f.status.textContent, /QR ditemukan/);
});

test('permission failure stops cleanly and preserves manual/photo paths', async () => {
    const f = fixture({rejectPermission: true});
    await f.start.fire('click');
    assert.equal(f.tracks[0].stopped, false);
    assert.equal(f.video.srcObject, null);
    assert.equal(f.start.disabled, false);
    assert.match(f.status.textContent, /izin ditolak/);
    assert.equal(f.photo.disabled, false);
    assert.equal(f.choose.disabled, false);
});

test('cancel and page leave both stop the stream and cancel pending frame work', async () => {
    const f = fixture({detection: []});
    await f.start.fire('click');
    assert.equal(f.tracks[0].stopped, false);
    assert.equal(f.frames.size, 1);
    await f.stop.fire('click');
    assert.equal(f.tracks[0].stopped, true);
    assert.equal(f.frames.size, 0);

    const second = fixture({detection: []});
    await second.start.fire('click');
    second.listeners.get('pagehide')();
    assert.equal(second.tracks[0].stopped, true);
    assert.equal(second.frames.size, 0);
});

test('decoder error stops stream and photo decode closes its local bitmap', async () => {
    const broken = fixture({detection: () => { throw new Error('decode failed'); }});
    await broken.start.fire('click');
    assert.equal(broken.tracks[0].stopped, true);
    assert.match(broken.status.textContent, /galat/);

    const photo = fixture({detection: [{rawValue: 'ABC123'}]});
    photo.photo.files = [{size: 50}];
    await photo.photo.fire('change');
    assert.equal(photo.bitmapState.closed, true);
    assert.deepEqual(photo.redirects, ['https://verif.example.test/index.php?code=ABC123']);
});


test('local QR library fallback waits for click and navigates only to the local form', async () => {
    const status = element(), video = element(), start = element(), stop = element(), photo = element();
    const host = element(); host.id = 'qr-fallback';
    const listeners = new Map(), docListeners = new Map(), redirects = [];
    const state = {starts: 0, stops: 0, clears: 0, startArgs: null, scanFiles: 0, last: null};
    class FakeHtml5Qrcode {
        constructor(id) { this.id = id; state.last = this; }
        async start(camera, config, success) {
            state.starts++; state.startArgs = [camera, config]; this.success = success;
        }
        async stop() { state.stops++; }
        async clear() { state.clears++; }
        async scanFile() { state.scanFiles++; return 'ABC123'; }
    }
    const panel = {
        querySelector(selector) {
            return ({
                '[role=status]': status, video,
                '[data-scan-start]': start, '[data-scan-stop]': stop,
                '[data-qr-fallback]': host,
            })[selector] ?? null;
        },
        querySelectorAll() { return [photo]; },
        appendChild(node) { node.parentNode = this; },
    };
    const document = {
        hidden: false,
        createElement() { return {...element(), style: {}, remove() {}}; },
        addEventListener(name, fn) { docListeners.set(name, fn); },
        removeEventListener(name) { docListeners.delete(name); },
    };
    const window = {
        addEventListener(name, fn) { listeners.set(name, fn); },
        removeEventListener(name) { listeners.delete(name); },
        location: {assign(url) { redirects.push(url); }},
    };
    const cleanup = setupScanner(panel, {action: '/index.php'}, {
        window, document, Html5Qrcode: FakeHtml5Qrcode,
        navigate(url) { redirects.push(url); },
        baseUrl: 'https://verif.example.test',
    });

    assert.equal(state.starts, 0);
    await start.fire('click');
    assert.equal(state.starts, 1);
    assert.deepEqual(state.startArgs[0], {facingMode: 'environment'});
    assert.equal(state.startArgs[1].fps, 5);
    assert.equal(host.hidden, false);

    state.last.success('https://outside.invalid/verify?code=ABC123');
    assert.deepEqual(redirects, ['https://verif.example.test/index.php?code=ABC123']);
    assert.equal(state.stops, 1);
    assert.equal(host.hidden, true);

    cleanup();
});

test('local QR library fallback decodes selected image and stops on page leave', async () => {
    const status = element(), video = element(), start = element(), stop = element(), photo = element();
    const host = element(); host.id = 'qr-fallback';
    const listeners = new Map(), docListeners = new Map(), redirects = [];
    const state = {starts: 0, stops: 0, clears: 0, scanFiles: 0, last: null};
    class FakeHtml5Qrcode {
        constructor(id) { this.id = id; state.last = this; }
        async start() { state.starts++; }
        async stop() { state.stops++; }
        async clear() { state.clears++; }
        async scanFile() { state.scanFiles++; return 'ZXCV12'; }
    }
    const panel = {
        querySelector(selector) {
            return ({'[role=status]':status, video, '[data-scan-start]':start,
                '[data-scan-stop]':stop, '[data-qr-fallback]':host})[selector] ?? null;
        },
        querySelectorAll() { return [photo]; },
        appendChild(node) { node.parentNode = this; },
    };
    const document = {
        hidden: false,
        createElement() { return {...element(), style: {}, remove() {}}; },
        addEventListener(name, fn) { docListeners.set(name, fn); },
        removeEventListener(name) { docListeners.delete(name); },
    };
    const window = {
        addEventListener(name, fn) { listeners.set(name, fn); },
        removeEventListener(name) { listeners.delete(name); },
        location: {assign() {}},
    };
    const cleanup = setupScanner(panel, {action:'/index.php'}, {
        window, document, Html5Qrcode:FakeHtml5Qrcode,
        navigate(url) { redirects.push(url); }, baseUrl:'https://verif.example.test',
    });
    photo.files = [{size:100}];
    await photo.fire('change');
    assert.equal(state.scanFiles, 1);
    assert.deepEqual(redirects, ['https://verif.example.test/index.php?code=ZXCV12']);

    await start.fire('click');
    docListeners.get('visibilitychange') && (document.hidden = true, docListeners.get('visibilitychange')());
    await Promise.resolve();
    assert.ok(state.stops >= 1);
    cleanup();
});
