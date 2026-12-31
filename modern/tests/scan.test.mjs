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
