/**
 * LiveKit music bot. One participant per room, track name "music".
 * The DJ mic is a different participant, so muting it does not stop this track.
 *
 * POST /v1/start | /v1/update | /v1/stop
 * GET  /v1/status?room_id=
 * Header: x-music-bot-token
 */
import http from 'node:http';
import { spawn } from 'node:child_process';

const PORT = Number(process.env.MUSIC_BOT_PORT || 58110);
const TOKEN = String(process.env.MUSIC_BOT_TOKEN || '<CHANGE_ME>');
const SAMPLE_RATE = 48000;
const CHANNELS = 2;
const FRAME_SAMPLES = 480; // per channel, 10 ms
const FRAME_BYTES = FRAME_SAMPLES * CHANNELS * 2;
// Fill this much PCM before the track is published so the opening is not garbled.
const PREBUFFER_MS = 1500;
// Native queue. Capture completes inline while the buffer stays under this.
// Crossing it defers the callback and stalls the process, so the pacer stays
// far below it. Empty for 100ms inserts silence, so keep a small lead.
const SOURCE_QUEUE_MS = 2000;
const LEAD_MS = 400;
// How much decoded PCM may sit in the process before ffmpeg is paused.
const PENDING_HIGH_FRAMES = 60;
const PENDING_LOW_FRAMES = 20;
// LiveKit musicHighQualityStereo preset. Speech is 24 kbps mono / VOIP.
const MUSIC_BITRATE = 128000n;

const rooms = new Map();
const startChains = new Map();

function json(res, code, body) {
  const raw = JSON.stringify(body);
  res.writeHead(code, {
    'Content-Type': 'application/json',
    'Content-Length': Buffer.byteLength(raw),
  });
  res.end(raw);
}

function readBody(req) {
  return new Promise((resolve, reject) => {
    const chunks = [];
    let size = 0;
    req.on('data', (chunk) => {
      size += chunk.length;
      if (size > 65536) {
        reject(new Error('body too large'));
        req.destroy();
        return;
      }
      chunks.push(chunk);
    });
    req.on('end', () => {
      if (!chunks.length) {
        resolve({});
        return;
      }
      try {
        resolve(JSON.parse(Buffer.concat(chunks).toString('utf8')));
      } catch (err) {
        reject(err);
      }
    });
    req.on('error', reject);
  });
}

const rtcDist = new URL('./node_modules/@livekit/rtc-node/dist/', import.meta.url);

/**
 * Native audio source with voice processing off. The SDK default turns on
 * echo cancellation, noise suppression, and auto gain, which hollow out music.
 */
class MusicAudioSource {
  constructor(sampleRate, numChannels, queueSizeMs) {
    this.release = () => {};
    this.promise = new Promise((resolve) => {
      this.release = resolve;
    });
    this.timeout = undefined;
    this.closed = false;
    this.sampleRate = sampleRate;
    this.numChannels = numChannels;
    this.queueSize = queueSizeMs;
    this.lastCapture = 0;
    this.currentQueueSize = 0;
    this._ready = this.#open(sampleRate, numChannels, queueSizeMs);
  }

  async #open(sampleRate, numChannels, queueSizeMs) {
    const [{ FfiClient, FfiHandle }, audioPb] = await Promise.all([
      import(new URL('ffi_client.js', rtcDist).href),
      import(new URL('proto/audio_frame_pb.js', rtcDist).href),
    ]);
    const options = new audioPb.AudioSourceOptions({
      echoCancellation: false,
      noiseSuppression: false,
      autoGainControl: false,
    });
    const req = new audioPb.NewAudioSourceRequest({
      type: audioPb.AudioSourceType.AUDIO_SOURCE_NATIVE,
      options,
      sampleRate,
      numChannels,
      queueSizeMs,
    });
    const res = FfiClient.instance.request({
      message: { case: 'newAudioSource', value: req },
    });
    this.ffiHandle = new FfiHandle(res.source.handle.id);
    this._captureRequest = audioPb.CaptureAudioFrameRequest;
    this._clearRequest = audioPb.ClearAudioBufferRequest;
    this._ffi = FfiClient;
  }

  async ready() {
    await this._ready;
  }

  get queuedDuration() {
    return Math.max(
      this.currentQueueSize - Number(process.hrtime.bigint() / 1000000n) + this.lastCapture,
      0,
    );
  }

  clearQueue() {
    if (!this.ffiHandle) {
      return;
    }
    const req = new this._clearRequest({ sourceHandle: this.ffiHandle.handle });
    this._ffi.instance.request({
      message: { case: 'clearAudioBuffer', value: req },
    });
    this.currentQueueSize = 0;
    this.release();
  }

  async captureFrame(frame) {
    await this._ready;
    if (this.closed) {
      throw new Error('AudioSource is closed');
    }
    if (frame.samplesPerChannel === 0) {
      return;
    }
    const now = Number(process.hrtime.bigint() / 1000000n);
    const elapsed = this.lastCapture === 0 ? 0 : now - this.lastCapture;
    const frameDurationMs = (frame.samplesPerChannel / frame.sampleRate) * 1000;
    this.currentQueueSize = Math.max(this.currentQueueSize - elapsed, 0) + frameDurationMs;
    this.lastCapture = now;
    if (this.timeout) {
      clearTimeout(this.timeout);
    }
    this.timeout = setTimeout(this.release, this.currentQueueSize);
    const req = new this._captureRequest({
      sourceHandle: this.ffiHandle.handle,
      buffer: frame.protoInfo(),
    });
    const res = this._ffi.instance.request({
      message: { case: 'captureAudioFrame', value: req },
    });
    const cb = await this._ffi.instance.waitFor((ev) => {
      return ev.message.case === 'captureAudioFrame' && ev.message.value.asyncId === res.asyncId;
    });
    if (cb.error) {
      throw new Error(cb.error);
    }
  }

  async close() {
    if (this.closed) {
      return;
    }
    this.closed = true;
    if (this.ffiHandle) {
      try {
        this.ffiHandle.dispose();
      } catch (err) {
        // Room disconnect may already have released the source.
      }
      this.ffiHandle = null;
    }
  }
}

function applyGain(buf, volume) {
  const gain = Math.max(0, Math.min(100, Number(volume) || 0)) / 100;
  if (gain === 1) {
    return gain;
  }
  for (let i = 0; i + 1 < buf.length; i += 2) {
    let sample = buf.readInt16LE(i);
    sample = Math.max(-32768, Math.min(32767, Math.round(sample * gain)));
    buf.writeInt16LE(sample, i);
  }
  return gain;
}

// AudioFrame.protoInfo publishes this.data.buffer from byte 0, ignoring the
// view offset. A pooled Buffer therefore sends the wrong bytes (often zeros).
function ownedPcm(frameBuf) {
  const sampleCount = FRAME_SAMPLES * CHANNELS;
  const samples = new Int16Array(sampleCount);
  for (let i = 0; i < sampleCount; i++) {
    samples[i] = frameBuf.readInt16LE(i * 2);
  }
  return samples;
}

function frameRms(samples) {
  let acc = 0;
  for (let i = 0; i < samples.length; i++) {
    acc += samples[i] * samples[i];
  }
  return Math.sqrt(acc / samples.length);
}


class MusicRoom {
  constructor(roomId) {
    this.roomId = Number(roomId);
    this.identity = `music-bot-${this.roomId}`;
    this.generation = 0;
    this.playing = false;
    this.publishing = false;
    this.ended = false;
    this.volume = 80;
    this.offsetMs = 0;
    this.anchorMs = 0;
    this.samplesOut = 0;
    this.durationMs = 0;
    this.audioUrl = '';
    this.ffmpeg = null;
    this.lk = null;
    this.source = null;
    this.track = null;
    this.room = null;
    this.error = '';
  }

  positionMs() {
    // Wall clock from the first captured frame. Counting captured samples runs
    // ahead while ffmpeg fills the queue, which reported ~3000ms and then jumped back.
    let pos = this.offsetMs;
    if (this.playing && !this.ended && this.anchorMs > 0) {
      pos += Date.now() - this.anchorMs;
    }
    if (this.durationMs > 0) {
      pos = Math.min(pos, this.durationMs);
    }
    return Math.max(0, Math.round(pos));
  }

  status() {
    return {
      ok: true,
      room_id: this.roomId,
      identity: this.identity,
      publishing: this.publishing,
      is_playing: this.playing && !this.ended,
      ended: this.ended,
      position_ms: this.ended && this.durationMs > 0 ? this.durationMs : this.positionMs(),
      duration_ms: this.durationMs > 0 ? this.durationMs : null,
      volume: this.volume,
      error: this.error,
    };
  }

  async connect(opts) {
    const lk = await import('@livekit/rtc-node');
    this.lk = lk;
    const room = new lk.Room();
    await room.connect(String(opts.livekit_url), String(opts.token), {
      autoSubscribe: false,
      dynacast: false,
    });
    this.room = room;
    this.publication = null;
    this.trackPublished = false;
    this.source = new MusicAudioSource(SAMPLE_RATE, CHANNELS, SOURCE_QUEUE_MS);
    await this.source.ready();
    this.publishing = false;
  }

  async publishTrack() {
    if (this.trackPublished || !this.room || !this.source || !this.lk) {
      return;
    }
    const lk = this.lk;
    this.track = lk.LocalAudioTrack.createAudioTrack('music', this.source);
    const proto = await import(new URL('proto/room_pb.js', rtcDist).href);
    const publishOpts = new lk.TrackPublishOptions({
      // Music encode. DTX and RED are the speech path (about 24 kbps, chops quiet audio).
      dtx: false,
      red: false,
      simulcast: false,
      source: lk.TrackSource.SOURCE_SCREENSHARE_AUDIO,
      audioEncoding: new proto.AudioEncoding({ maxBitrate: MUSIC_BITRATE }),
    });
    this.publication = await this.room.localParticipant.publishTrack(this.track, publishOpts);
    this.trackPublished = true;
    this.publishing = true;
    if (this.anchorMs === 0) {
      this.anchorMs = Date.now();
    }
    const mime = this.publication?.mimeType || this.publication?.info?.mimeType || '';
    const features = this.publication?.info?.audioFeatures || this.publication?.audioFeatures || [];
    process.stdout.write(
      `music publish mime=${mime || 'unknown'} rate=${SAMPLE_RATE} ch=${CHANNELS} bitrate=${MUSIC_BITRATE} dtx=0 red=0 aec=0 ns=0 agc=0 features=${JSON.stringify(features)}\n`,
    );
  }

  async unpublishCurrent() {
    const publication = this.publication;
    const room = this.room;
    this.publication = null;
    this.trackPublished = false;
    this.publishing = false;
    this.track = null;
    if (!publication || !room || !room.localParticipant) {
      return;
    }
    const sid = publication.sid || publication.info?.sid;
    if (!sid || typeof room.localParticipant.unpublishTrack !== 'function') {
      return;
    }
    try {
      await room.localParticipant.unpublishTrack(sid, false);
    } catch (err) {
      this.error = err instanceof Error ? err.message : String(err);
    }
  }

  stopFfmpeg() {
    const proc = this.ffmpeg;
    this.ffmpeg = null;
    if (!proc) {
      return;
    }
    proc.stdout.removeAllListeners('data');
    proc.kill('SIGKILL');
  }

  spawnFfmpeg() {
    this.stopFfmpeg();
    const args = [
      '-hide_banner',
      '-loglevel',
      'error',
    ];
    // Start at 0 with no input seek. -ss 0 still makes ffmpeg reposition after
    // the first buffer and the track jumps backward.
    if (this.offsetMs >= 50) {
      args.push('-ss', Math.max(0, this.offsetMs / 1000).toFixed(3));
    }
    args.push(
      '-i',
      this.audioUrl,
      '-vn',
      // One decode to interleaved s16 stereo at 48 kHz. swr precision 28 is the high-quality resampler.
      '-af',
      'aresample=resampler=swr:osr=48000:ochl=stereo:precision=28:dither_method=triangular_hp',
      '-f',
      's16le',
      '-acodec',
      'pcm_s16le',
      '-ac',
      String(CHANNELS),
      '-ar',
      String(SAMPLE_RATE),
      'pipe:1',
    );
    const proc = spawn('ffmpeg', args, { stdio: ['ignore', 'pipe', 'pipe'] });
    this.ffmpeg = proc;
    let errBuf = '';
    proc.stderr.on('data', (chunk) => {
      errBuf += chunk.toString();
      if (errBuf.length > 2000) {
        errBuf = errBuf.slice(-2000);
      }
    });
    proc.on('exit', () => {
      if (this.ffmpeg === proc && this.error === '' && errBuf.toLowerCase().includes('error')) {
        this.error = errBuf.trim().slice(0, 300);
      }
    });
    return proc;
  }

    async pump(gen, proc) {
    const lk = this.lk;
    // Chunk list, not one growing Buffer. Concatenating the whole decode on
    // each ffmpeg write blocked the process and chopped the publish.
    const chunks = [];
    let pendingBytes = 0;
    const highWater = FRAME_BYTES * PENDING_HIGH_FRAMES;
    const lowWater = FRAME_BYTES * PENDING_LOW_FRAMES;
    const onData = (chunk) => {
      if (!chunk.length) {
        return;
      }
      chunks.push(chunk);
      pendingBytes += chunk.length;
      if (pendingBytes >= highWater) {
        proc.stdout.pause();
      }
    };
    proc.stdout.on('data', onData);

    const pullFrame = () => {
      const frame = Buffer.allocUnsafe(FRAME_BYTES);
      let filled = 0;
      while (filled < FRAME_BYTES) {
        const head = chunks[0];
        const need = FRAME_BYTES - filled;
        if (head.length <= need) {
          head.copy(frame, filled);
          filled += head.length;
          chunks.shift();
        } else {
          head.copy(frame, filled, 0, need);
          chunks[0] = head.subarray(need);
          filled += need;
        }
      }
      pendingBytes -= FRAME_BYTES;
      if (proc.stdout.isPaused() && pendingBytes <= lowWater) {
        proc.stdout.resume();
      }
      return frame;
    };

    let gotAudio = false;
    const take = async () => {
      const deadline = Date.now() + (gotAudio ? 20000 : 5000);
      while (pendingBytes < FRAME_BYTES) {
        if (this.generation !== gen) {
          return null;
        }
        if (proc.stdout.isPaused()) {
          proc.stdout.resume();
        }
        if (proc.killed || (proc.exitCode !== null && pendingBytes === 0)) {
          return null;
        }
        if (Date.now() > deadline) {
          return null;
        }
        await new Promise((resolve) => setTimeout(resolve, 10));
        if (proc.exitCode !== null && pendingBytes < FRAME_BYTES) {
          return null;
        }
      }
      gotAudio = true;
      return pullFrame();
    };

    const stats = { frames: 0, silent: 0, rmsSum: 0 };
    let loggedPcm = false;
    const emit = async (frameBuf) => {
      const gain = applyGain(frameBuf, this.volume);
      const samples = ownedPcm(frameBuf);
      const rms = frameRms(samples);
      stats.frames += 1;
      stats.rmsSum += rms;
      if (rms < 200) {
        stats.silent += 1;
      }
      const frame = new lk.AudioFrame(samples, SAMPLE_RATE, CHANNELS, FRAME_SAMPLES);
      await this.source.captureFrame(frame);
      this.samplesOut += FRAME_SAMPLES;
      if (!loggedPcm && stats.frames >= 200) {
        loggedPcm = true;
        const silentPct = ((100 * stats.silent) / stats.frames).toFixed(1);
        const meanRms = Math.round(stats.rmsSum / stats.frames);
        process.stdout.write(
          `music pcm room=${this.roomId} frames=${stats.frames} silent=${silentPct}% rms=${meanRms} gain=${gain}\n`,
        );
      }
    };

    // Buffer PCM locally, then publish, then feed the source. Capturing into
    // the native source before the track exists never completes, so the old
    // queuedDuration gate never published and bot_active stayed false.
    // Once the track is up, do not prebuffer again: the native queue would
    // play silence for that whole gap.
    const pre = [];
    if (!this.trackPublished) {
      while (pre.length * 10 < PREBUFFER_MS && this.generation === gen && this.playing) {
        const frameBuf = await take();
        if (!frameBuf) {
          break;
        }
        pre.push(frameBuf);
      }
      if (this.generation === gen && this.playing && pre.length > 0) {
        process.stdout.write(`music prebuffer room=${this.roomId} frames=${pre.length}\n`);
        await this.publishTrack();
        if (this.resolveFirstAudio) {
          this.resolveFirstAudio(this.trackPublished);
          this.resolveFirstAudio = null;
        }
      }
    } else if (this.anchorMs === 0) {
      this.anchorMs = Date.now();
    }
    if (this.trackPublished) {
      // Stay ~400ms ahead of the clock. A burst past the native queue stalls
      // capture; letting it run dry inserts silence. setTimeout yields so
      // volume and status stay responsive.
      let sent = 0;
      const origin = Date.now();
      const pace = async () => {
        const lead = sent * 10 - (Date.now() - origin);
        if (lead > LEAD_MS) {
          await new Promise((resolve) => setTimeout(resolve, lead - LEAD_MS));
        }
      };
      for (const frameBuf of pre) {
        if (this.generation !== gen || !this.playing) {
          break;
        }
        await pace();
        if (this.generation !== gen || !this.playing) {
          break;
        }
        await emit(frameBuf);
        sent += 1;
      }
      while (this.generation === gen && this.playing) {
        const frameBuf = await take();
        if (!frameBuf) {
          break;
        }
        await pace();
        if (this.generation !== gen || !this.playing) {
          break;
        }
        await emit(frameBuf);
        sent += 1;
      }
    }

    proc.stdout.off('data', onData);
    if (this.generation === gen && this.playing && this.trackPublished) {
      this.playing = false;
      this.ended = true;
      if (this.durationMs > 0) {
        this.offsetMs = this.durationMs;
        this.samplesOut = 0;
      }
    }
    return this.trackPublished && gotAudio;
  }

    async startPlayback(waitForAudio) {
    this.ended = false;
    this.error = '';
    this.samplesOut = 0;
    this.anchorMs = 0;
    const gen = ++this.generation;
    let resolveFirst = null;
    const firstAudio = new Promise((resolve) => {
      resolveFirst = resolve;
    });
    this.resolveFirstAudio = resolveFirst;
    const proc = this.spawnFfmpeg();
    const pumping = this.pump(gen, proc);
    pumping.catch((err) => {
      this.error = err instanceof Error ? err.message : String(err);
      if (this.resolveFirstAudio) {
        this.resolveFirstAudio(false);
        this.resolveFirstAudio = null;
      }
    });
    if (!waitForAudio) {
      return true;
    }
    const started = await Promise.race([
      firstAudio,
      new Promise((resolve) => setTimeout(() => resolve(false), 8000)),
    ]);
    if (this.generation !== gen) {
      return false;
    }
    if (!started || !this.trackPublished) {
      this.error = this.error || 'music bot produced no audio';
      this.playing = false;
      this.generation += 1;
      this.stopFfmpeg();
      return false;
    }
    return true;
  }

  applyStartOpts(opts) {
    const nextUrl = String(opts.audio_url || '');
    if (nextUrl !== '') {
      this.audioUrl = nextUrl;
    }
    if (opts.volume !== undefined && opts.volume !== null) {
      this.volume = Math.max(0, Math.min(100, Number(opts.volume)));
    }
    const restart = opts.force_restart === true || opts.force_restart === 1
      || opts.force_restart === '1' || opts.force_restart === 'true';
    if (opts.position_ms !== undefined && opts.position_ms !== null && opts.position_ms !== '') {
      this.offsetMs = Math.max(0, Number(opts.position_ms) || 0);
    } else if (restart) {
      this.offsetMs = 0;
    }
    if (opts.duration_ms !== undefined && Number(opts.duration_ms) > 0) {
      this.durationMs = Number(opts.duration_ms);
    }
  }

  // Start again on the participant already in the room. Same audio_url restarts.
  async restart(opts) {
    this.applyStartOpts(opts);
    this.generation += 1;
    this.playing = false;
    this.stopFfmpeg();
    if (this.source && typeof this.source.clearQueue === 'function') {
      this.source.clearQueue();
    }
    await this.unpublishCurrent();
    this.playing = opts.is_playing !== false;
    this.ended = false;
    this.error = '';
    this.samplesOut = 0;
    this.anchorMs = 0;
    this.publishing = false;
    if (this.audioUrl === '') {
      this.error = 'audio_url required';
      return this.status();
    }
    if (!this.room || !this.source) {
      return this.start(opts);
    }
    process.stdout.write(`music replace room=${this.roomId} position_ms=${this.offsetMs}\n`);
    if (!this.playing) {
      return this.status();
    }
    const ok = await this.startPlayback(true);
    if (!ok) {
      this.publishing = false;
    }
    return this.status();
  }

  async start(opts) {
    await this.close();
    this.audioUrl = '';
    this.applyStartOpts(opts);
    this.playing = opts.is_playing !== false;
    this.samplesOut = 0;
    this.ended = false;
    this.error = '';
    this.publishing = false;
    this.trackPublished = false;
    this.publication = null;
    if (this.audioUrl === '') {
      this.error = 'audio_url required';
      return this.status();
    }
    try {
      await this.connect(opts);
    } catch (err) {
      this.error = err instanceof Error ? err.message : String(err);
      this.publishing = false;
      await this.close();
      return this.status();
    }
    if (this.playing) {
      const ok = await this.startPlayback(true);
      if (!ok) {
        this.publishing = false;
        await this.close();
      }
    }
    return this.status();
  }

  async update(opts) {
    if (!this.publishing || !this.room) {
      this.error = 'music bot is not publishing';
      return this.status();
    }
    const previousVolume = this.volume;
    if (opts.volume !== undefined && opts.volume !== null) {
      this.volume = Math.max(0, Math.min(100, Number(opts.volume)));
    }
    if (opts.duration_ms !== undefined && Number(opts.duration_ms) > 0) {
      this.durationMs = Number(opts.duration_ms);
    }
    const nextUrl = opts.audio_url ? String(opts.audio_url) : '';
    const urlChanged = nextUrl !== '' && nextUrl !== this.audioUrl;
    // Volume and pause must not seek. position_ms alone is a sync tick.
    // A DJ scrub sets seek or scrub true.
    const explicitSeek = opts.seek === true || opts.seek === 1 || opts.seek === '1' || opts.seek === 'true'
      || opts.scrub === true || opts.scrub === 1 || opts.scrub === '1' || opts.scrub === 'true';
    const hasPos = Object.prototype.hasOwnProperty.call(opts, 'position_ms')
      && opts.position_ms !== null
      && opts.position_ms !== '';
    const requestedPos = hasPos ? Number(opts.position_ms) : NaN;
    const seek = explicitSeek && Number.isFinite(requestedPos) && Math.abs(requestedPos - this.positionMs()) > 250;
    const playFlag = opts.is_playing;
    if (urlChanged) {
      this.audioUrl = nextUrl;
    }
    if (seek) {
      this.offsetMs = Math.max(0, Number(opts.position_ms));
      this.anchorMs = 0;
      this.samplesOut = 0;
      this.ended = false;
      if (this.source && typeof this.source.clearQueue === 'function') {
        this.source.clearQueue();
      }
      process.stdout.write(`music seek room=${this.roomId} position_ms=${this.offsetMs}\n`);
    } else if (this.volume !== previousVolume && !urlChanged) {
      process.stdout.write(`music gain room=${this.roomId} volume=${this.volume}\n`);
    }
    if (playFlag !== undefined) {
      this.playing = Boolean(playFlag);
    }
    const restart = urlChanged || seek || (this.playing && !this.ffmpeg);
    if (!this.playing) {
      this.generation += 1;
      this.stopFfmpeg();
      if (this.source && typeof this.source.clearQueue === 'function') {
        this.source.clearQueue();
      }
      this.offsetMs = this.positionMs();
      this.anchorMs = 0;
      this.samplesOut = 0;
      return this.status();
    }
    if (restart) {
      this.ended = false;
      const ok = await this.startPlayback(false);
      if (!ok) {
        this.error = this.error || 'failed to resume music';
      }
    }
    return this.status();
  }

  async close() {
    this.generation += 1;
    this.playing = false;
    this.publishing = false;
    this.stopFfmpeg();
    try {
      if (this.room) {
        await this.room.disconnect();
      }
    } catch (err) {
      this.error = err instanceof Error ? err.message : String(err);
    }
    if (this.source && typeof this.source.close === 'function') {
      try {
        await this.source.close();
      } catch (err) {
        this.error = err instanceof Error ? err.message : String(err);
      }
    }
    this.room = null;
    this.track = null;
    this.source = null;
  }

  async stop() {
    await this.close();
    return this.status();
  }
}

const server = http.createServer(async (req, res) => {
  try {
    const header = String(req.headers['x-music-bot-token'] || '');
    if (header !== TOKEN) {
      json(res, 401, { ok: false, error: 'unauthorized' });
      return;
    }
    const url = new URL(req.url || '/', 'http://127.0.0.1');
    if (req.method === 'GET' && url.pathname === '/v1/status') {
      const roomId = Number(url.searchParams.get('room_id') || 0);
      const room = rooms.get(roomId);
      if (!room) {
        json(res, 200, { ok: true, publishing: false, ended: false, is_playing: false, position_ms: 0, identity: `music-bot-${roomId}` });
        return;
      }
      json(res, 200, room.status());
      return;
    }
    if (req.method !== 'POST') {
      json(res, 404, { ok: false, error: 'not found' });
      return;
    }
    const body = await readBody(req);
    const roomId = Number(body.room_id || 0);
    if (roomId <= 0) {
      json(res, 400, { ok: false, error: 'room_id required' });
      return;
    }
    if (url.pathname === '/v1/start') {
      const prev = startChains.get(roomId) || Promise.resolve();
      const run = prev.catch(() => {}).then(async () => {
        const existing = rooms.get(roomId);
        if (existing && existing.room) {
          let status = await existing.restart(body);
          if (!status.publishing && body.is_playing !== false) {
            await existing.stop();
            rooms.delete(roomId);
            const room = new MusicRoom(roomId);
            rooms.set(roomId, room);
            status = await room.start(body);
            if (!status.publishing) {
              rooms.delete(roomId);
            }
          }
          return status;
        }
        if (existing) {
          await existing.stop();
        }
        const room = new MusicRoom(roomId);
        rooms.set(roomId, room);
        const status = await room.start(body);
        if (!status.publishing) {
          rooms.delete(roomId);
        }
        return status;
      });
      startChains.set(roomId, run);
      const status = await run;
      if (startChains.get(roomId) === run) {
        startChains.delete(roomId);
      }
      if (!status.publishing) {
        process.stdout.write(`music start failed room=${roomId} error=${status.error || 'not publishing'}\n`);
      }
      json(res, status.publishing ? 200 : 502, status);
      return;
    }
    const room = rooms.get(roomId);
    if (url.pathname === '/v1/stop') {
      if (room) {
        await room.stop();
        rooms.delete(roomId);
      }
      json(res, 200, { ok: true, publishing: false, identity: `music-bot-${roomId}` });
      return;
    }
    if (url.pathname === '/v1/update') {
      if (!room || !room.publishing) {
        json(res, 409, { ok: false, publishing: false, error: 'music bot is not publishing' });
        return;
      }
      json(res, 200, await room.update(body));
      return;
    }
    json(res, 404, { ok: false, error: 'not found' });
  } catch (err) {
    json(res, 500, { ok: false, publishing: false, error: err instanceof Error ? err.message : String(err) });
  }
});

server.listen(PORT, '127.0.0.1', () => {
  process.stdout.write(`livekit music bot listening on 127.0.0.1:${PORT}\n`);
});
