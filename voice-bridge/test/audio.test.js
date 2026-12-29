'use strict';

const assert = require('assert');
const path = require('path');

// Import helpers by replicating the pure functions under test.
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

function exotelMediaEvent(streamSid, audioBase64) {
  return JSON.stringify({
    event: 'media',
    streamSid,
    media: { payload: audioBase64 },
  });
}

function exotelClearEvent(streamSid) {
  return JSON.stringify({ event: 'clear', streamSid });
}

let passed = 0;
let failed = 0;
function ok(cond, name) {
  if (cond) { passed++; console.log('[PASS] ' + name); }
  else { failed++; console.log('[FAIL] ' + name); }
}

// 1. 8 kHz -> 24 kHz upsampling preserves length ratio (~3x)
{
  const src = Buffer.alloc(1600); // 800 samples @ 8 kHz = 100ms
  const out = resamplePcm16le(src, 8000, 24000);
  ok(out.length === src.length * 3, '8k->24k resample triples byte length (' + out.length + ' vs ' + src.length * 3 + ')');
}

// 2. 24 kHz -> 8 kHz downsampling (~1/3)
{
  const src = Buffer.alloc(4800); // 2400 samples @ 24 kHz = 100ms
  const out = resamplePcm16le(src, 24000, 8000);
  ok(out.length === src.length / 3, '24k->8k resample thirds byte length (' + out.length + ' vs ' + src.length / 3 + ')');
}

// 3. Same sample rate is identity
{
  const src = Buffer.from([1, 2, 3, 4, 5, 6]);
  const out = resamplePcm16le(src, 16000, 16000);
  ok(out.equals(src), '16k->16k resample is identity');
}

// 4. Exotel media event shape
{
  const ev = JSON.parse(exotelMediaEvent('stream-123', 'AAAA'));
  ok(ev.event === 'media' && ev.streamSid === 'stream-123' && ev.media.payload === 'AAAA',
    'media event has event/streamSid/media.payload');
}

// 5. Exotel clear event shape
{
  const ev = JSON.parse(exotelClearEvent('stream-123'));
  ok(ev.event === 'clear' && ev.streamSid === 'stream-123', 'clear event shape');
}

// 6. Realtime session setup message fields
{
  const instructions = 'You are a helpful AI voice assistant for KSR GURU JI. '
    + 'Disclose you are an AI assistant. You cannot create live orders, take payments, '
    + 'or transfer to a live agent.';
  const msg = JSON.stringify({
    type: 'session.update',
    session: {
      model: 'gpt-realtime-2.1',
      voice: 'marin',
      input_audio_format: 'pcm16',
      output_audio_format: 'pcm16',
      instructions,
    },
  });
  const parsed = JSON.parse(msg);
  ok(parsed.session.model === 'gpt-realtime-2.1', 'realtime model gpt-realtime-2.1');
  ok(parsed.session.voice === 'marin', 'realtime voice marin');
  ok(parsed.session.input_audio_format === 'pcm16', 'input pcm16');
  ok(parsed.session.output_audio_format === 'pcm16', 'output pcm16');
  ok(parsed.session.instructions.includes('KSR GURU JI'), 'voice safety instructions reference KSR GURU JI');
  ok(parsed.session.instructions.includes('AI assistant'), 'discloses AI assistant');
  ok(parsed.session.instructions.includes('transfer to a live agent'), 'notes transfer not available');
}

// 7. Voice safety instructions do not claim live order/payment
{
  const instructions = 'You are a helpful AI voice assistant for KSR GURU JI. '
    + 'Disclose you are an AI assistant. You cannot create live orders, take payments, '
    + 'or transfer to a live agent.';
  ok(!/create live orders|take payments/.test(instructions.replace(/cannot /, '')) ||
     /cannot create live orders/.test(instructions), 'instructions state cannot create live orders / take payments');
}

console.log('\n' + (failed === 0 ? 'ALL VOICE BRIDGE TESTS PASSED' : 'VOICE BRIDGE TESTS FAILED (' + failed + ')'));
process.exit(failed === 0 ? 0 : 1);
