// Size budgets (DESIGN.md §12, CONVENTIONS.md §5), in gzip bytes. Reads the Vite
// manifest, gzips each entry's JavaScript (with the chunks it imports) and CSS,
// and the Inter Latin font file, compares them with budgets.json, prints a table
// and exits 1 if anything is over. The Filament theme entry is back-office only and
// is not counted. Node built-ins only.
//
//   --manifest <file>   default public/build/manifest.json (files are read next to it)
//   --budgets <file>    default budgets.json
//   --fonts <dir>       default public/fonts
import { existsSync, readFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { gzipSync } from 'node:zlib';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const args = process.argv.slice(2);
const option = (name, fallback) => {
    const at = args.indexOf(`--${name}`);
    return at >= 0 ? resolve(args[at + 1]) : join(root, fallback);
};

const manifestPath = option('manifest', 'public/build/manifest.json');
const budgets = JSON.parse(readFileSync(option('budgets', 'budgets.json'), 'utf8'));
const fontsDir = option('fonts', 'public/fonts');
const EXCLUDED = /^resources\/css\/filament\//;
const LATIN_FONT = 'inter-latin-wght-normal.woff2';

if (!existsSync(manifestPath)) {
    console.error(`budget: ${manifestPath} not found. Run npm run build first.`);
    process.exit(1);
}
const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
const buildDir = dirname(manifestPath);
const gzipped = (path) => gzipSync(readFileSync(path), { level: 9 }).length;

function jsFiles(key, seen = new Set()) {
    if (seen.has(key) || !manifest[key]) return seen;
    seen.add(key);
    for (const imported of manifest[key].imports ?? []) jsFiles(imported, seen);
    return seen;
}

const rows = [];
for (const [key, entry] of Object.entries(manifest)) {
    if (!entry.isEntry || EXCLUDED.test(key)) continue;

    if (entry.file.endsWith('.js')) {
        const chunks = [...jsFiles(key)].map((k) => manifest[k].file);
        rows.push({ name: key, kind: 'js', bytes: chunks.reduce((sum, file) => sum + gzipped(join(buildDir, file)), 0) });
        const css = [...new Set([...jsFiles(key)].flatMap((k) => manifest[k].css ?? []))];
        if (css.length > 0) {
            rows.push({ name: `${key} (css)`, kind: 'css', bytes: css.reduce((sum, file) => sum + gzipped(join(buildDir, file)), 0) });
        }
    } else if (entry.file.endsWith('.css')) {
        rows.push({ name: key, kind: 'css', bytes: gzipped(join(buildDir, entry.file)) });
    }
}

const font = join(fontsDir, LATIN_FONT);
if (existsSync(font)) {
    rows.push({ name: `fonts/${LATIN_FONT}`, kind: 'font_latin', bytes: gzipped(font) });
}

let over = 0;
console.log('budget (gzip bytes)');
for (const row of rows) {
    const limit = budgets[row.kind];
    const ok = typeof limit === 'number' && row.bytes <= limit;
    if (!ok) over++;
    console.log(`  ${ok ? 'ok  ' : 'OVER'}  ${row.kind.padEnd(10)} ${String(row.bytes).padStart(7)} / ${String(limit).padStart(7)}  ${row.name}`);
}
if (over > 0) {
    console.error(`budget: ${over} over budget`);
    process.exit(1);
}
console.log('budget: all within budget');
