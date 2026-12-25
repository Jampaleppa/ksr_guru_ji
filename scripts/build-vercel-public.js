/**
 * scripts/build-vercel-public.js
 * Populates public/ with allowlisted static assets only for Vercel CDN.
 * PHP scripts, configs, databases, tests, and private uploads stay excluded
 * so api/index.php executes cleanly via vercel-php without raw PHP exposure.
 */
'use strict';

const fs = require('fs');
const path = require('path');
const zlib = require('zlib');

const rootDir = path.resolve(__dirname, '..');
const outDir = path.join(rootDir, 'public');

const EXCLUDED_TOP_DIRS = new Set([
  '.git',
  '.github',
  '.netlify',
  '.vercel',
  '.vscode',
  '.andromity',
  'android',
  'api',
  'database',
  'downloads',
  'includes',
  'invoices',
  'ios',
  'logs',
  'node_modules',
  'payment-core',
  'public',
  'scratch',
  'scripts',
  'storage',
  'tests',
  'www',
]);

const EXCLUDED_REL_PREFIXES = [
  'admin/database',
  'uploads/temp',
  'uploads/receipts',
  'WhatsApp/vendor',
  'WhatsApp/storage',
  'WhatsApp/telehealth/medicine/uploads/prescriptions',
];

const EXCLUDED_FILENAMES = new Set([
  'sw.js',
  '_worker.js',
]);

const ALLOWED_EXTENSIONS = new Set([
  '.css',
  '.js',
  '.png',
  '.jpg',
  '.jpeg',
  '.gif',
  '.svg',
  '.ico',
  '.webp',
  '.woff',
  '.woff2',
  '.ttf',
  '.eot',
  '.mp3',
  '.wav',
]);

function isExcludedRelPath(relUnix) {
  for (const prefix of EXCLUDED_REL_PREFIXES) {
    if (relUnix === prefix || relUnix.startsWith(prefix + '/')) {
      return true;
    }
  }
  return false;
}

function copyStaticAssets(srcDir, relBase) {
  const entries = fs.readdirSync(srcDir, { withFileTypes: true });
  for (const entry of entries) {
    const relUnix = relBase ? `${relBase}/${entry.name}` : entry.name;

    if (!relBase && entry.isDirectory() && EXCLUDED_TOP_DIRS.has(entry.name)) {
      continue;
    }
    if (isExcludedRelPath(relUnix)) {
      continue;
    }

    const srcPath = path.join(srcDir, entry.name);
    const destPath = path.join(outDir, relUnix);

    if (entry.isDirectory()) {
      copyStaticAssets(srcPath, relUnix);
      continue;
    }
    if (!entry.isFile()) {
      continue;
    }
    if (!relBase && EXCLUDED_FILENAMES.has(entry.name)) {
      continue;
    }
    const ext = path.extname(entry.name).toLowerCase();
    if (!ALLOWED_EXTENSIONS.has(ext)) {
      continue;
    }

    fs.mkdirSync(path.dirname(destPath), { recursive: true });
    fs.copyFileSync(srcPath, destPath);
    copiedCount++;
  }
}

/**
 * Scans ZIP Central Directory entries without external dependencies and returns
 * file names plus a helper to extract an uncompressed or DEFLATE entry buffer.
 */
function inspectZipEntries(buf) {
  if (!Buffer.isBuffer(buf) || buf.length < 64 || buf.readUInt32LE(0) !== 0x04034b50) {
    return null;
  }
  let eocdOffset = -1;
  const minOffset = Math.max(0, buf.length - 65557);
  for (let i = buf.length - 22; i >= minOffset; i--) {
    if (buf.readUInt32LE(i) === 0x06054b50) {
      eocdOffset = i;
      break;
    }
  }
  if (eocdOffset < 0) return null;

  const cdSize = buf.readUInt32LE(eocdOffset + 12);
  const cdOffset = buf.readUInt32LE(eocdOffset + 16);
  if (cdOffset + cdSize > eocdOffset) return null;

  const hasApkSigV2 =
    cdOffset >= 40 &&
    buf.subarray(cdOffset - 16, cdOffset).toString('ascii') === 'APK Sig Block 42';

  const entries = new Map();
  let pos = cdOffset;
  while (pos + 46 <= cdOffset + cdSize) {
    if (buf.readUInt32LE(pos) !== 0x02014b50) break;
    const method = buf.readUInt16LE(pos + 10);
    const compSize = buf.readUInt32LE(pos + 20);
    const nameLen = buf.readUInt16LE(pos + 28);
    const extraLen = buf.readUInt16LE(pos + 30);
    const commentLen = buf.readUInt16LE(pos + 32);
    const localHeaderOffset = buf.readUInt32LE(pos + 42);
    const name = buf.subarray(pos + 46, pos + 46 + nameLen).toString('utf8');
    entries.set(name, { method, compSize, localHeaderOffset });
    pos += 46 + nameLen + extraLen + commentLen;
  }

  function readEntryData(name) {
    try {
      const meta = entries.get(name);
      if (!meta || meta.localHeaderOffset + 30 > buf.length) return null;
      if (buf.readUInt32LE(meta.localHeaderOffset) !== 0x04034b50) return null;
      const lNameLen = buf.readUInt16LE(meta.localHeaderOffset + 26);
      const lExtraLen = buf.readUInt16LE(meta.localHeaderOffset + 28);
      const dataStart = meta.localHeaderOffset + 30 + lNameLen + lExtraLen;
      if (dataStart > buf.length || dataStart + meta.compSize > buf.length) return null;
      const raw = buf.subarray(dataStart, dataStart + meta.compSize);
      if (meta.method === 0) return raw;
      if (meta.method === 8) return zlib.inflateRawSync(raw);
      return null;
    } catch (_) {
      return null;
    }
  }

  return { entries, hasApkSigV2, readEntryData };
}

function isValidCompiledApk(filePath) {
  try {
    const stat = fs.statSync(filePath);
    if (!stat.isFile() || stat.size < 65536) return false;
    const buf = fs.readFileSync(filePath);
    const zip = inspectZipEntries(buf);
    if (!zip) return false;
    if (!zip.entries.has('classes.dex') || !zip.entries.has('resources.arsc')) return false;

    const manifestBuf = zip.readEntryData('AndroidManifest.xml');
    if (!manifestBuf || manifestBuf.length < 8) return false;
    const headTxt = manifestBuf.subarray(0, 16).toString('utf8').trimStart();
    if (headTxt.startsWith('<?xml') || headTxt.startsWith('<manifest')) return false;
    if (manifestBuf[0] !== 0x03 || manifestBuf[1] !== 0x00) return false;

    const names = Array.from(zip.entries.keys());
    const hasSf = names.some((n) => /^META-INF\/[^/]+\.SF$/i.test(n));
    const hasCert = names.some((n) => /^META-INF\/[^/]+\.(RSA|DSA|EC)$/i.test(n));
    return zip.hasApkSigV2 || (hasSf && hasCert);
  } catch (_) {
    return false;
  }
}

function isValidAppBundle(filePath) {
  try {
    const stat = fs.statSync(filePath);
    if (!stat.isFile() || stat.size < 65536) return false;
    const buf = fs.readFileSync(filePath);
    const zip = inspectZipEntries(buf);
    if (!zip) return false;
    return zip.entries.has('BundleConfig.pb') && zip.entries.has('base/manifest/AndroidManifest.xml');
  } catch (_) {
    return false;
  }
}

function copyValidatedDownloads() {
  const dlSrcDir = path.join(rootDir, 'downloads');
  const dlDestDir = path.join(outDir, 'downloads');
  if (!fs.existsSync(dlSrcDir)) return;

  for (const entry of fs.readdirSync(dlSrcDir, { withFileTypes: true })) {
    if (!entry.isFile()) continue;
    const ext = path.extname(entry.name).toLowerCase();
    const srcPath = path.join(dlSrcDir, entry.name);
    let allow = false;

    if (ext === '.mobileconfig') {
      const head = fs.readFileSync(srcPath, 'utf8').slice(0, 2048);
      allow = head.includes('<?xml') && head.includes('<plist') && head.includes('PayloadContent');
    } else if (ext === '.apk') {
      allow = isValidCompiledApk(srcPath);
      if (!allow) {
        console.warn(`[build-vercel-public] Skipped invalid/uncompiled stub: downloads/${entry.name}`);
      }
    } else if (ext === '.aab') {
      allow = isValidAppBundle(srcPath);
      if (!allow) {
        console.warn(`[build-vercel-public] Skipped invalid/uncompiled stub: downloads/${entry.name}`);
      }
    }

    if (allow) {
      fs.mkdirSync(dlDestDir, { recursive: true });
      fs.copyFileSync(srcPath, path.join(dlDestDir, entry.name));
      copiedCount++;
    }
  }
}

let copiedCount = 0;
fs.rmSync(outDir, { recursive: true, force: true });
fs.mkdirSync(outDir, { recursive: true });
copyStaticAssets(rootDir, '');
copyValidatedDownloads();
console.log(`Built Vercel public/ directory with ${copiedCount} static assets.`);
