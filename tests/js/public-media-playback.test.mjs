import test from 'node:test';
import assert from 'node:assert/strict';
import { shouldPlayPublicVideo, createPublicVideoPlayback } from '../../resources/js/public-media-playback.js';

test('inline video plays only when intersecting, visible, in its active slide and movement is allowed', () => {
    assert.equal(shouldPlayPublicVideo(true, true, true), true);
    assert.equal(shouldPlayPublicVideo(false, true, true), false);
    assert.equal(shouldPlayPublicVideo(true, false, true), false);
    assert.equal(shouldPlayPublicVideo(true, true, false), false);
    assert.equal(shouldPlayPublicVideo(true, true, true, true), false);
});

class Video extends EventTarget {
    controls = false;
    autoplay = false;
    loop = false;
    playsInline = false;
    muted = true;
    paused = true;
    ended = false;
    requests = 0;
    blocked = false;
    controlsList = { add() {} };
    getAttribute() { return null; }
    play() {
        this.requests++;
        if (this.blocked) return Promise.reject(new Error('Autoplay blocked'));
        this.paused = false;
        this.dispatchEvent(new Event('play'));
        return Promise.resolve();
    }
    pause() {
        if (this.paused) return;
        this.paused = true;
        this.dispatchEvent(new Event('pause'));
    }
}

test('audible autoplay starts once, pauses outside view, and respects manual pause', () => {
    const video = new Video();
    const playback = createPublicVideoPlayback(video);
    playback.reset();
    assert.equal(video.muted, false);
    playback.synchronize(false);
    assert.equal(video.requests, 0);
    playback.synchronize(true);
    playback.synchronize(true);
    assert.equal(video.requests, 1);
    playback.synchronize(false);
    assert.equal(video.paused, true);
    playback.synchronize(true);
    assert.equal(video.requests, 2);
    video.pause();
    playback.synchronize(false);
    playback.synchronize(true);
    assert.equal(video.requests, 2);
    playback.dispose();
    assert.equal(video.controls, false);
    assert.equal(video.muted, true);
});

test('disabled autoplay and reduced motion permit explicit playback', () => {
    const video = new Video();
    const playback = createPublicVideoPlayback(video);
    playback.reset({ autoplay: false, sound: false });
    playback.synchronize(true);
    assert.equal(video.requests, 0);
    assert.equal(video.muted, true);
    assert.equal(video.controls, true);
    playback.reset({ autoplay: true, sound: false });
    playback.synchronize(true, true);
    assert.equal(video.requests, 0);
    video.play();
    playback.synchronize(true, true);
    assert.equal(video.paused, false);
    playback.synchronize(false, true);
    assert.equal(video.paused, true);
    playback.dispose();
});

test('browser rejection does not mute the video or retry while visibility is unchanged', async () => {
    const video = new Video();
    video.blocked = true;
    const playback = createPublicVideoPlayback(video);
    playback.reset();
    playback.synchronize(true);
    await Promise.resolve();
    playback.synchronize(true);
    assert.equal(video.requests, 1);
    assert.equal(video.muted, false);
    assert.equal(video.controls, true);
    playback.synchronize(false);
    video.blocked = false;
    playback.synchronize(true);
    assert.equal(video.requests, 2);
    playback.dispose();
});
