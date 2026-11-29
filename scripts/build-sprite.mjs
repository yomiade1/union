// Builds the icon sprite (DESIGN.md §3) from resources/svg/icons/*.svg into
// public/build/icons.svg, one <symbol id="i-name"> per file. Node built-ins only.
//
// Fails when an icon file is not used: every name must appear as
// <x-ui.icon name="..."> (or icon="..." on another x-ui component, such as
// <x-ui.icon-button icon="help">) in a Blade file under resources/ or modules/, or be
// listed in resources/svg/dynamic-icons.txt (names chosen at runtime). Also fails
// when a Blade file uses a name that has no file.
//
//   node scripts/build-sprite.mjs            check, then write the sprite
//   node scripts/build-sprite.mjs --check    check only
//   --root <dir>                             project folder (default: this repo)
import { mkdirSync, readdirSync, readFileSync, statSync, writeFileSync, existsSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const args = process.argv.slice(2);
const checkOnly = args.includes('--check');
const rootAt = args.indexOf('--root');
const root = rootAt >= 0 ? resolve(args[rootAt + 1]) : resolve(dirname(fileURLToPath(import.meta.url)), '..');

const iconDir = join(root, 'resources/svg/icons');
const dynamicFile = join(root, 'resources/svg/dynamic-icons.txt');
const out = join(root, 'public/build/icons.svg');

function bladeFiles(dir) {
    if (!existsSync(dir)) return [];
    const found = [];
    for (const name of readdirSync(dir)) {
        if (name === 'node_modules') continue;
        const path = join(dir, name);
        if (statSync(path).isDirectory()) found.push(...bladeFiles(path));
        else if (name.endsWith('.blade.php')) found.push(path);
    }
    return found;
}

const icons = new Map();
for (const file of existsSync(iconDir) ? readdirSync(iconDir).sort() : []) {
    if (!file.endsWith('.svg')) continue;
    const name = file.slice(0, -4);
    const svg = readFileSync(join(iconDir, file), 'utf8');
    const viewBox = svg.match(/viewBox="([^"]+)"/)?.[1] ?? '0 0 24 24';
    const body = svg.replace(/^[\s\S]*?<svg[^>]*>/, '').replace(/<\/svg>\s*$/, '').trim();
    icons.set(name, { viewBox, body });
}

const used = new Map();
for (const file of [...bladeFiles(join(root, 'resources')), ...bladeFiles(join(root, 'modules'))]) {
    const text = readFileSync(file, 'utf8');
    const matches = [
        ...text.matchAll(/<x-ui\.icon\s[^>]*?\bname="([a-z0-9-]+)"/g),
        ...text.matchAll(/<x-ui\.[a-z-]+\s[^>]*?\bicon="([a-z0-9-]+)"/g),
    ];
    for (const match of matches) {
        if (!used.has(match[1])) used.set(match[1], file.slice(root.length + 1));
    }
}
const dynamic = existsSync(dynamicFile)
    ? readFileSync(dynamicFile, 'utf8').split('\n').map((line) => line.replace(/#.*/, '').trim()).filter(Boolean)
    : [];

const errors = [];
for (const [name, file] of used) {
    if (!icons.has(name)) errors.push(`icon "${name}" is used in ${file} but resources/svg/icons/${name}.svg does not exist`);
}
for (const name of dynamic) {
    if (!icons.has(name)) errors.push(`icon "${name}" is listed in dynamic-icons.txt but resources/svg/icons/${name}.svg does not exist`);
}
for (const name of icons.keys()) {
    if (!used.has(name) && !dynamic.includes(name)) {
        errors.push(`icon "${name}" is not used: remove resources/svg/icons/${name}.svg or list it in dynamic-icons.txt`);
    }
}

if (errors.length > 0) {
    for (const error of errors) console.error(`build-sprite: ${error}`);
    process.exit(1);
}

if (!checkOnly) {
    const symbols = [...icons].map(([name, { viewBox, body }]) => `<symbol id="i-${name}" viewBox="${viewBox}">${body}</symbol>`);
    mkdirSync(dirname(out), { recursive: true });
    writeFileSync(out, `<svg xmlns="http://www.w3.org/2000/svg">${symbols.join('')}</svg>\n`);
}
console.log(`build-sprite: ${icons.size} icons ok${checkOnly ? '' : ', wrote public/build/icons.svg'}`);
