// Builds the white stamp glyphs used by the strip renderer and the pass icons.
// Source: Tabler Icons (MIT), from node_modules/@tabler/icons. Run: node scripts/build-wallet-icons.mjs
import { Resvg } from '@resvg/resvg-js';
import { mkdirSync, readFileSync, writeFileSync, existsSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const src = join(root, 'node_modules/@tabler/icons/icons');
const out = join(root, 'resources/wallet/icons');
mkdirSync(out, { recursive: true });

// our name => tabler name (filled variant preferred: solid glyphs read better as cut-outs)
const icons = {
    check: 'check', star: 'star', heart: 'heart', scissors: 'scissors', coffee: 'coffee',
    cup: 'cup', burger: 'burger', paw: 'paw', sparkle: 'sparkles', leaf: 'leaf',
    dumbbell: 'barbell', crown: 'crown', gift: 'gift',
};
const BASE = 48;

for (const [name, tabler] of Object.entries(icons)) {
    const filled = join(src, 'filled', `${tabler}.svg`);
    const path = existsSync(filled) && name !== 'gift' && name !== 'check' ? filled : join(src, 'outline', `${tabler}.svg`);
    const svg = readFileSync(path, 'utf8').replaceAll('currentColor', '#FFFFFF');

    for (const scale of [1, 2, 3]) {
        const png = new Resvg(svg, { fitTo: { mode: 'width', value: BASE * scale }, background: 'rgba(0,0,0,0)' }).render().asPng();
        writeFileSync(join(out, `${name}@${scale}x.png`), png);
    }
    console.log(name, '<-', path.replace(src, ''));
}
