import { createRequire } from 'node:module';
import { readFileSync, readdirSync, statSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const require = createRequire(join(root, 'package.json'));
const { compile } = require('tailwindcss');

function phpFiles(dir) {
  return readdirSync(dir).flatMap((name) => {
    const p = join(dir, name);
    return statSync(p).isDirectory() ? phpFiles(p) : p.endsWith('.php') ? [p] : [];
  });
}

function candidates(files) {
  const found = new Set();
  for (const f of files) {
    for (const raw of readFileSync(f, 'utf8').split(/[\s"'`<>]+/)) {
      if (!raw) continue;
      found.add(raw);
      found.add(raw.replace(/^[([{,;]+|[)\]},;]+$/g, ''));
    }
  }
  return [...found].filter(Boolean);
}

async function loadStylesheet(id, base) {
  const path = id === 'tailwindcss' || id.startsWith('tailwindcss/') ? require.resolve(id === 'tailwindcss' ? 'tailwindcss/index.css' : id) : resolve(base, id);
  return { path, base: dirname(path), content: readFileSync(path, 'utf8') };
}

const source = readFileSync(join(root, 'assets-src/input.css'), 'utf8');
const compiler = await compile(source, { base: join(root, 'assets-src'), loadStylesheet });
const css = compiler.build(candidates([...phpFiles(join(root, 'resources/views')), ...phpFiles(join(root, 'app'))]));

const min = css.replace(/\/\*[\s\S]*?\*\//g, '').replace(/\s*\n\s*/g, '\n').trim();
writeFileSync(join(root, 'public/assets/app.css'), min + '\n');
console.log(`public/assets/app.css: ${(min.length / 1024).toFixed(1)} KB`);
