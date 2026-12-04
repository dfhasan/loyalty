// WCAG 2.1 contrast, mirroring app/Support/Branding/Contrast.php so the editor warns before the server rejects.

export const isHex = (value) => /^#[0-9A-Fa-f]{6}$/.test(value ?? '');

function rgb(hex) {
    const h = hex.replace('#', '');
    return [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16));
}

function luminance(hex) {
    const [r, g, b] = rgb(hex).map((v) => {
        const c = v / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

export function contrastRatio(a, b) {
    if (!isHex(a) || !isHex(b)) return 21;
    const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return (hi + 0.05) / (lo + 0.05);
}

function toHsl(hex) {
    const [r, g, b] = rgb(hex).map((v) => v / 255);
    const max = Math.max(r, g, b);
    const min = Math.min(r, g, b);
    const l = (max + min) / 2;
    if (max === min) return [0, 0, l];
    const d = max - min;
    const s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
    let h;
    if (max === r) h = (g - b) / d + (g < b ? 6 : 0);
    else if (max === g) h = (b - r) / d + 2;
    else h = (r - g) / d + 4;
    return [h / 6, s, l];
}

function fromHsl(h, s, l) {
    let r;
    let g;
    let b;
    if (s === 0) {
        r = g = b = l;
    } else {
        const q = l < 0.5 ? l * (1 + s) : l + s - l * s;
        const p = 2 * l - q;
        const hue = (t) => {
            if (t < 0) t += 1;
            if (t > 1) t -= 1;
            if (t < 1 / 6) return p + (q - p) * 6 * t;
            if (t < 1 / 2) return q;
            if (t < 2 / 3) return p + (q - p) * (2 / 3 - t) * 6;
            return p;
        };
        [r, g, b] = [hue(h + 1 / 3), hue(h), hue(h - 1 / 3)];
    }
    return '#' + [r, g, b].map((v) => Math.round(v * 255).toString(16).padStart(2, '0')).join('').toUpperCase();
}

/** Closest colour (same hue, shifted lightness) that reaches `min` against `bg`. */
export function nearestCompliant(fg, bg, min = 4.5) {
    if (!isHex(fg) || !isHex(bg)) return fg;
    if (contrastRatio(fg, bg) >= min) return fg.toUpperCase();
    const [h, s, l] = toHsl(fg);
    let best = null;
    for (const dir of [1, -1]) {
        for (let step = 1; step <= 100; step++) {
            const lightness = l + (dir * step) / 100;
            if (lightness < 0 || lightness > 1) break;
            const candidate = fromHsl(h, s, lightness);
            if (contrastRatio(candidate, bg) >= min) {
                if (!best || step < best[0]) best = [step, candidate];
                break;
            }
        }
    }
    if (best) return best[1];
    return contrastRatio('#FFFFFF', bg) >= contrastRatio('#000000', bg) ? '#FFFFFF' : '#000000';
}
