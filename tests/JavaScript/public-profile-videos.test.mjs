import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import { readFileSync } from 'node:fs';

const source = readFileSync(new URL('../../public/js/public-profile-videos.js', import.meta.url), 'utf8');
const element = (extra = {}) => ({
    listeners: {}, addEventListener(name, fn) { this.listeners[name] = fn; }, ...extra,
});

test('loads only on click and releases playback and restores focus when closed', () => {
    const player = element({
        play() { this.played = true; return Promise.resolve(); },
        pause() { this.paused = true; }, load() { this.reloaded = true; },
        removeAttribute(key) { delete this[key]; },
    });
    const title = {};
    const error = { hidden: true };
    const close = element();
    const dialog = element({
        open: false,
        showModal() { this.open = true; },
        close() { this.open = false; this.listeners.close(); },
        getBoundingClientRect() { return { left: 10, right: 100, top: 10, bottom: 100 }; },
        querySelector(key) { return {video: player, h3: title, '.dv-video-error': error, '.dv-video-close': close}[key]; },
    });
    const card = element({ dataset: {videoTitle: 'Video 1', videoUrl: '/watermarked/video', videoPoster: '/watermarked/poster'}, focus() { this.focused = true; } });
    const body = {style: {overflow: 'auto'}};
    const section = {querySelector: () => dialog, querySelectorAll: () => [card]};
    vm.runInNewContext(source, {document: {body, querySelector: () => section}});
    assert.equal(player.src, undefined);
    card.listeners.click();
    assert.equal(player.src, '/watermarked/video');
    assert.equal(player.poster, '/watermarked/poster');
    assert.equal(dialog.open, true);
    assert.equal(body.style.overflow, 'hidden');
    assert.equal(player.played, true);
    close.listeners.click();
    assert.equal(player.paused, true);
    assert.equal(player.src, undefined);
    assert.equal(player.reloaded, true);
    assert.equal(card.focused, true);
    assert.equal(body.style.overflow, 'auto');
    card.listeners.click();
    dialog.listeners.click({target: dialog, clientX: 0, clientY: 0});
    assert.equal(dialog.open, false);
    assert.equal(player.src, undefined);
});

test('does nothing on profiles without videos', () => {
    vm.runInNewContext(source, {document: {querySelector: () => null}});
});
