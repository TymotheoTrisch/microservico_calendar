import { readdirSync, readFileSync, statSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { join } from 'node:path';

const distAssetsDirectory = fileURLToPath(new URL('../dist/assets/', import.meta.url));
const maxInitialBytes = 340 * 1024;
const maxMsalChunkBytes = 260 * 1024;

const assetNames = readdirSync(distAssetsDirectory);

const jsAssets = assetNames
  .filter((name) => name.endsWith('.js'))
  .map((name) => ({
    name,
    path: join(distAssetsDirectory, name),
    size: statSync(join(distAssetsDirectory, name)).size,
  }));

const initialBundle = jsAssets.find((asset) => asset.name.startsWith('index-'));

if (!initialBundle) {
  throw new Error('Bundle inicial nao encontrado em dist/assets. Rode o build antes da verificacao.');
}

const msalBundle = jsAssets.find((asset) => asset.name.startsWith('msalClient-'));
const failures = [];

if (initialBundle.size > maxInitialBytes) {
  failures.push(`Bundle inicial acima do limite: ${formatKb(initialBundle.size)} > ${formatKb(maxInitialBytes)} (${initialBundle.name})`);
}

if (msalBundle && msalBundle.size > maxMsalChunkBytes) {
  failures.push(`Chunk MSAL acima do limite: ${formatKb(msalBundle.size)} > ${formatKb(maxMsalChunkBytes)} (${msalBundle.name})`);
}

if (failures.length > 0) {
  console.error(failures.join('\n'));
  process.exit(1);
}

const manifestPath = join(distAssetsDirectory, '..', '.vite', 'manifest.json');
const manifestExists = safeRead(manifestPath);

console.log(`Bundle inicial: ${formatKb(initialBundle.size)} (${initialBundle.name})`);
if (msalBundle) {
  console.log(`Chunk MSAL: ${formatKb(msalBundle.size)} (${msalBundle.name})`);
}
if (manifestExists) {
  console.log('Manifesto Vite encontrado.');
}
console.log('Bundle budget: OK');

function formatKb(bytes) {
  return `${(bytes / 1024).toFixed(2)} kB`;
}

function safeRead(path) {
  try {
    readFileSync(path, 'utf8');
    return true;
  } catch {
    return false;
  }
}
