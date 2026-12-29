'use strict';

const http = require('http');
const url = require('url');
const { WebSocketServer } = require('ws');

require('dotenv').config();

// -----------------------------------------------------------------------
// Configuration (from private env; .env is outside source control)
// -----------------------------------------------------------------------

const ENABLED = process.env.VOICE_BRIDGE_ENABLED === 'true';
const MODE = process.env.VOICE_BRIDGE_MODE || 'demo';
const STREAM_TOKEN = process.env.EXOTEL_STREAM_TOKEN || '';
const ACCOUNT_SID = process.env.EXOTEL_ACCOUNT_SID || '';
const OPENAI_API_KEY = process.env.OPENAI_API_KEY || '';
const REALTIME_MODEL = process.env.OPENAI_REALTIME_MODEL || 'gpt-realtime-2.1';
const REALTIME_VOICE = process.env.OPENAI_REALTIME_VOICE || 'marin';
const MAX_CALLS = parseInt(process.env.VOICE_BRIDGE_MAX_CALLS || '10', 10);
const MAX_CALL_SECONDS = parseInt(process.env.VOICE_BRIDGE_MAX_CALL_SECONDS || '600', 10);
const IP_ALLOWLIST = process.env.EXOTEL_IP_ALLOWLIST
  ? process.env.EXOTEL_IP_ALLOWLIST.split(',').map(s => s.trim()).filter(Boolean)
  : [];
const PORT = parseInt(process.env.PORT || '8090', 10);

// -----------------------------------------------------------------------
// Safety: refuse WebSocket upgrades if not fully configured.
// -----------------------------------------------------------------------

function isConfigured() {
  return (
    ENABLED &&
    MODE === 'openai' &&
    Boolean(OPENAI_API_KEY) &&
    STREAM_TOKEN.length >= 32 &&
    Boolean(ACCOUNT_SID)
  );
}

function ipAllowed(ip) {
  if (IP_ALLOWLIST.length === 0) return true;
  return IP_ALLOWLIST.includes(ip);
}

// Redact the stream token from any access logs.
function redactedUrl(u) {
  try {
    const p = new URL(u, 'http://x');
    p.searchParams.set('token', '[REDACTED]');
    return p.toString();
  } catch (e) {
    return '[REDACTED]';
  }
}

let activeCalls = 0;

// -----------------------------------------------------------------------
// Audio protocol helpers (PCM16LE)
// -----------------------------------------------------------------------

// Resample PCM16LE mono from `fromHz` to `toHz` using linear interpolation.
function resamplePcm16le(buffer, fromHz, toHz) {
  if (fromHz === toHz) return buffer;
  const src = new Int16Array(buffer.buffer, buffer.byteOffset, buffer.length / 2);
  const ratio = fromHz / toHz;
  const outLen = Math.floor(src.length / ratio);
  const out = new Int16Array(outLen);
  for (let i = 0; i < outLen; i++) {
    const pos = i * ratio;
    const idx = Math.floor(pos);
    const frac = pos - idx;
    const a = src[idx] || 0;
    const b = src[idx + 1] || 0;
    out[i] = Math.round(a + (b - a) * frac);
  }
  return Buffer.from(out.buffer);
}

// Build an Exotel JSON media event.
function exotelMediaEvent(streamSid, audioBase64) {
  return JSON.stringify({
    event: 'media',
    streamSid,
    media: { payload: audioBase64 },
  });
}

// Build an Exotel clear event (used on caller interruption).
function exotelClearEvent(streamSid) {
  return JSON.stringify({ event: 'clear', streamSid });
}

// -----------------------------------------------------------------------
// OpenAI Realtime session helper (demo mode does not call OpenAI).
// -----------------------------------------------------------------------

function buildRealtimeSessionMessage() {
  return JSON.stringify({
    type: 'session.update',
    session: {
      model: REALTIME_MODEL,
      voice: REALTIME_VOICE,
      input_audio_format: 'pcm16',
      output_audio_format: 'pcm16',
      input_audio_transcription: { model: 'whisper-1' },
      turn_detection: { type: 'server_vad', threshold: 0.5, prefix_padding_ms: 300, silence_duration_ms: 500 },
      instructions: 'You are a helpful AI voice assistant for KSR GURU JI. '
        + 'Disclose you are an AI assistant. You cannot create live orders, take payments, '
        + 'or transfer to a live agent. If the caller asks to speak to a person, explain '
        + 'that live transfer is not yet available.',
    },
  });
}

// -----------------------------------------------------------------------
// Voice call bridge (demo mode: echoes back without OpenAI).
// -----------------------------------------------------------------------

class VoiceCall {
  constructor(ws, streamSid, accountSid, sampleRate) {
    this.ws = ws;
    this.streamSid = streamSid;
    this.accountSid = accountSid;
    this.sampleRate = sampleRate || 8000;
    this.started = Date.now();
    this.closed = false;
    this.openai = null;
    this.interruptScheduled = false;
  }

  isOverTime() {
    return MAX_CALL_SECONDS > 0 && (Date.now() - this.started) > MAX_CALL_SECONDS * 1000;
  }

  close() {
    if (this.closed) return;
    this.closed = true;
    if (this.openai) {
      try { this.openai.close(); } catch (e) { /* ignore */ }
      this.openai = null;
    }
    activeCalls = Math.max(0, activeCalls - 1);
  }
}

// -----------------------------------------------------------------------
// HTTP server: health endpoint only.
// -----------------------------------------------------------------------

const server = http.createServer((req, res) => {
  const parsed = url.parse(req.url, true);
  const ip = req.socket.remoteAddress;

  if (parsed.pathname === '/health') {
    const configured = isConfigured();
    const body = JSON.stringify({
      ok: configured && ENABLED && MODE === 'openai',
      enabled: ENABLED,
      mode: MODE,
      configured,
      activeCalls,
      maxCalls: MAX_CALLS,
      ipAllowed: ipAllowed(ip),
    });
    res.writeHead(configured ? 200 : 503, { 'Content-Type': 'application/json' });
    res.end(body);
    return;
  }

  res.writeHead(404, { 'Content-Type': 'application/json' });
  res.end(JSON.stringify({ error: 'not found' }));
});

server.listen(PORT, () => {
  // eslint-disable-next-line no-console
  console.log(`[voice-bridge] listening on :${PORT} enabled=${ENABLED} mode=${MODE}`);
});

// -----------------------------------------------------------------------
// WebSocket: /exotel/agent?token=<STREAM_TOKEN>&sample-rate=<rate>
// -----------------------------------------------------------------------

const wss = new WebSocketServer({ server, path: '/exotel/agent' });

wss.on('connection', (ws, req) => {
  const ip = req.socket.remoteAddress;
  const parsed = url.parse(req.url, true);
  const token = parsed.query.token || '';
  const sampleRate = parseInt(parsed.query['sample-rate'] || '8000', 10);

  // Log redacted URL only.
  // eslint-disable-next-line no-console
  console.log('[voice-bridge] WS connect path=' + redactedUrl(req.url) + ' ip=' + ip);

  if (!ENABLED) {
    ws.close(1008, 'voice bridge disabled');
    return;
  }
  if (!isConfigured()) {
    ws.close(1008, 'voice bridge incompletely configured');
    return;
  }
  if (token !== STREAM_TOKEN) {
    ws.close(1008, 'invalid stream token');
    return;
  }
  if (!ipAllowed(ip)) {
    ws.close(1008, 'ip not allowed');
    return;
  }
  if (activeCalls >= MAX_CALLS) {
    ws.close(1013, 'concurrent call cap reached');
    return;
  }

  activeCalls++;
  const call = new VoiceCall(ws, null, ACCOUNT_SID, sampleRate);

  ws.on('message', (raw) => {
    if (call.closed) return;
    let msg;
    try { msg = JSON.parse(raw); } catch (e) { return; }

    const event = msg.event;

    if (event === 'start') {
      call.streamSid = msg.streamSid;
      call.accountSid = msg.accountSid || call.accountSid;
      // eslint-disable-next-line no-console
      console.log('[voice-bridge] start stream=' + call.streamSid + ' account=' + call.accountSid);
      if (call.accountSid !== ACCOUNT_SID) {
        ws.close(1008, 'unexpected Exotel account SID');
        return;
      }
      if (MODE === 'openai') {
        // In a real deployment this would open the OpenAI Realtime WebSocket
        // and bridge audio both directions. Staging demo only echoes silence.
        call.openai = null;
      }
      return;
    }

    if (event === 'media') {
      const payload = msg.media && msg.media.payload;
      if (!payload) return;
      const inbound = Buffer.from(payload, 'base64');
      // Convert Exotel 8/16/24 kHz -> 24 kHz for OpenAI Realtime (demo: no-op).
      const at24k = resamplePcm16le(inbound, call.sampleRate, 24000);
      // Echo converted audio back to Exotel at its negotiated sample rate.
      const back = resamplePcm16le(at24k, 24000, call.sampleRate);
      ws.send(exotelMediaEvent(call.streamSid, back.toString('base64')));
      return;
    }

    if (event === 'dtmf') {
      // eslint-disable-next-line no-console
      console.log('[voice-bridge] dtmf digit=' + msg.digit);
      if (msg.digit === '0') {
        // Transfer not yet available in Stage 6.
        ws.send(exotelMediaEvent(call.streamSid, Buffer.from(new Int16Array(1600)).toString('base64')));
      }
      return;
    }

    if (event === 'mark') {
      return;
    }

    if (event === 'stop') {
      call.close();
      ws.close(1000, 'call stopped');
      return;
    }
  });

  ws.on('close', () => {
    call.close();
  });

  ws.on('error', () => {
    call.close();
  });
});

// -----------------------------------------------------------------------
// Graceful shutdown
// -----------------------------------------------------------------------

process.on('SIGTERM', () => {
  wss.close();
  server.close();
});

process.on('SIGINT', () => {
  wss.close();
  server.close();
});

module.exports = { server, isConfigured, ipAllowed, redactedUrl, VoiceCall };
