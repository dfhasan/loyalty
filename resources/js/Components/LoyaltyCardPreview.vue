<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

/**
 * Faithful preview of the wallet pass (spec §10.1). The stamp area is the server-rendered strip PNG,
 * so the preview and the real pass cannot drift; everything around it mirrors Apple's storeCard or
 * Google's loyalty layout. Tilts with pointer/device unless the user prefers reduced motion.
 */
const props = defineProps({
    design: { type: Object, required: true }, // { background, foreground, label, logoUrl, businessName }
    stripUrl: { type: String, required: true },
    stampsCount: { type: Number, default: 0 },
    stampsRequired: { type: Number, default: 8 },
    rewardTitle: { type: String, default: '' },
    rewardsAvailable: { type: Number, default: 0 },
    displayCode: { type: String, default: 'LC-7Q4K2M' },
    platform: { type: String, default: 'apple' }, // apple | google
    programName: { type: String, default: '' },
    qrValue: { type: String, default: null }, // shown as a real code only when qrSvg is given
    qrSvg: { type: String, default: null }, // trusted server-rendered SVG
    tilt: { type: Boolean, default: true },
});

// ---- strip: swap only once the new PNG has loaded, so edits never flash an empty card ----------
const shownStrip = ref(props.stripUrl);
const stripLoading = ref(false);
watch(() => props.stripUrl, (url) => {
    stripLoading.value = true;
    const img = new Image();
    img.onload = img.onerror = () => {
        if (url === props.stripUrl) {
            shownStrip.value = url;
            stripLoading.value = false;
        }
    };
    img.src = url;
});

// ---- tilt + glass highlight -------------------------------------------------------------------
const card = ref(null);
const rx = ref(0);
const ry = ref(0);
const glare = ref({ x: 30, y: 0 });
const active = ref(false);
let reduced = false;

function onPointerMove(event) {
    if (!props.tilt || reduced || !card.value) return;
    const rect = card.value.getBoundingClientRect();
    const x = (event.clientX - rect.left) / rect.width;
    const y = (event.clientY - rect.top) / rect.height;
    active.value = true;
    rx.value = (0.5 - y) * 10;
    ry.value = (x - 0.5) * 12;
    glare.value = { x: x * 100, y: y * 100 };
}

function onPointerLeave() {
    active.value = false;
    rx.value = 0;
    ry.value = 0;
    glare.value = { x: 30, y: 0 };
}

function onOrientation(event) {
    if (active.value || event.beta === null) return;
    const clamp = (v) => Math.max(-8, Math.min(8, v));
    rx.value = clamp((event.beta - 45) / 6);
    ry.value = clamp(event.gamma / 6);
    glare.value = { x: 50 + ry.value * 5, y: 50 - rx.value * 5 };
}

onMounted(() => {
    reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
    if (props.tilt && !reduced && 'DeviceOrientationEvent' in window && window.matchMedia?.('(pointer: coarse)').matches) {
        window.addEventListener('deviceorientation', onOrientation);
    }
});
onBeforeUnmount(() => window.removeEventListener('deviceorientation', onOrientation));

const cardStyle = computed(() => ({
    background: props.design.background,
    color: props.design.foreground,
    transform: `rotateX(${rx.value}deg) rotateY(${ry.value}deg)`,
    boxShadow: [
        'inset 0 1px 0 rgba(255,255,255,.14)',
        '0 1px 2px rgba(15,23,42,.08)',
        '0 6px 12px -4px rgba(15,23,42,.18)',
        `0 ${24 + rx.value}px 48px -16px rgba(15,23,42,.45)`,
    ].join(', '),
}));

const glareStyle = computed(() => ({
    background: `radial-gradient(110% 70% at ${glare.value.x}% ${glare.value.y}%, rgba(255,255,255,.20), rgba(255,255,255,0) 55%),
                 linear-gradient(180deg, rgba(255,255,255,.08), rgba(255,255,255,0) 28%)`,
}));

// ---- copy -------------------------------------------------------------------------------------
const remaining = computed(() => Math.max(1, props.stampsRequired - props.stampsCount));
const progressText = computed(() =>
    props.rewardsAvailable > 0 && props.stampsCount === 0
        ? 'Show this card to redeem your reward'
        : null,
);
const initial = computed(() => (props.design.businessName || '?').trim().charAt(0).toUpperCase());
const summary = computed(() => `${props.design.businessName}: ${props.stampsCount} / ${props.stampsRequired}`);

// ---- QR placeholder: deterministic pattern with real finder squares (not scannable by design) ----
const QR_N = 25;
const qrModules = computed(() => {
    let seed = 0;
    for (const ch of props.qrValue ?? props.displayCode) seed = (Math.imul(seed ^ ch.charCodeAt(0), 2654435761) >>> 0);
    const rand = () => {
        seed = (seed + 0x6d2b79f5) >>> 0;
        let t = seed;
        t = Math.imul(t ^ (t >>> 15), t | 1);
        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
    const inFinder = (x, y) => [[0, 0], [QR_N - 7, 0], [0, QR_N - 7]].some(([fx, fy]) => x >= fx - 1 && x < fx + 8 && y >= fy - 1 && y < fy + 8);
    const cells = [];
    for (let y = 0; y < QR_N; y++) {
        for (let x = 0; x < QR_N; x++) {
            if (!inFinder(x, y) && rand() > 0.52) cells.push([x, y]);
        }
    }
    return cells;
});
const finders = [[0, 0], [QR_N - 7, 0], [0, QR_N - 7]];
</script>

<template>
    <div class="mx-auto w-full max-w-[340px] select-none [perspective:1100px]" role="img" :aria-label="summary">
        <div
            ref="card"
            class="relative overflow-hidden transition-transform ease-out will-change-transform"
            :class="[platform === 'google' ? 'rounded-[22px]' : 'rounded-2xl', active ? 'duration-75' : 'duration-500']"
            :style="cardStyle"
            @pointermove="onPointerMove"
            @pointerleave="onPointerLeave"
        >
            <div class="pointer-events-none absolute inset-0 z-10" :style="glareStyle" />

            <!-- ============ Apple Wallet storeCard ============ -->
            <template v-if="platform === 'apple'">
                <div class="flex min-h-[56px] items-center gap-2.5 px-4 pb-2.5 pt-3.5">
                    <img v-if="design.logoUrl" :src="design.logoUrl" alt="" class="h-8 max-w-[110px] shrink-0 object-contain" />
                    <span class="truncate text-[15px] font-semibold tracking-tight">{{ design.businessName }}</span>
                    <div v-if="rewardsAvailable > 0" class="ms-auto shrink-0 text-end">
                        <div class="text-[10px] font-semibold uppercase tracking-wider" :style="{ color: design.label }">{{ $t('Rewards ready') }}</div>
                        <div class="tabular text-lg font-semibold leading-tight">{{ rewardsAvailable }}</div>
                    </div>
                </div>

                <div class="relative">
                    <img :src="shownStrip" alt="" class="block aspect-[375/123] w-full transition-opacity duration-200" :class="{ 'opacity-80': stripLoading }" draggable="false" />
                </div>

                <div class="grid grid-cols-2 gap-4 px-4 pt-3">
                    <div class="min-w-0">
                        <div class="text-[10px] font-semibold uppercase tracking-wider" :style="{ color: design.label }">{{ $t('Stamps') }}</div>
                        <div class="tabular text-[17px] font-medium leading-snug" dir="ltr">{{ stampsCount }} / {{ stampsRequired }}</div>
                    </div>
                    <div class="min-w-0 text-end">
                        <div class="text-[10px] font-semibold uppercase tracking-wider" :style="{ color: design.label }">{{ $t('Reward') }}</div>
                        <div class="truncate text-[17px] font-medium leading-snug">{{ rewardTitle || '—' }}</div>
                    </div>
                </div>
                <div class="px-4 pt-2.5">
                    <div class="text-[10px] font-semibold uppercase tracking-wider" :style="{ color: design.label }">{{ $t('Next reward') }}</div>
                    <div class="text-sm leading-snug">
                        {{ progressText ? $t(progressText) : $tChoice(':count more visit to your reward|:count more visits to your reward', remaining) }}
                    </div>
                </div>

                <div class="flex justify-center px-4 pb-5 pt-5">
                    <div class="rounded-lg bg-white px-2.5 pb-1.5 pt-2.5 text-center shadow-sm">
                        <div v-if="qrSvg" class="h-[118px] w-[118px] [&>svg]:h-full [&>svg]:w-full" v-html="qrSvg" />
                        <svg v-else :viewBox="`-1 -1 ${QR_N + 2} ${QR_N + 2}`" class="h-[118px] w-[118px]" shape-rendering="crispEdges" aria-hidden="true">
                            <rect v-for="([x, y], i) in qrModules" :key="i" :x="x" :y="y" width="1" height="1" fill="#111" />
                            <g v-for="([fx, fy], i) in finders" :key="'f' + i">
                                <rect :x="fx" :y="fy" width="7" height="7" fill="#111" />
                                <rect :x="fx + 1" :y="fy + 1" width="5" height="5" fill="#fff" />
                                <rect :x="fx + 2" :y="fy + 2" width="3" height="3" fill="#111" />
                            </g>
                        </svg>
                        <div class="tabular mt-1 text-[11px] font-medium tracking-[0.14em] text-slate-700" dir="ltr">{{ displayCode }}</div>
                    </div>
                </div>
            </template>

            <!-- ============ Google Wallet loyalty ============ -->
            <template v-else>
                <div class="px-5 pt-5">
                    <div class="flex items-center gap-3">
                        <div
                            class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-full ring-1 ring-black/5"
                            :class="{ 'bg-white': design.logoUrl }"
                            :style="design.logoUrl ? null : { background: design.foreground }"
                        >
                            <img v-if="design.logoUrl" :src="design.logoUrl" alt="" class="h-full w-full object-contain p-1" />
                            <span v-else class="text-sm font-semibold" :style="{ color: design.background }">{{ initial }}</span>
                        </div>
                        <span class="truncate text-sm font-medium opacity-90">{{ design.businessName }}</span>
                    </div>
                    <div class="mt-4 text-[22px] font-normal leading-tight tracking-tight">{{ programName || design.businessName }}</div>
                    <div class="mt-4 grid grid-cols-2 gap-4 pb-5">
                        <div>
                            <div class="text-xs opacity-75">{{ $t('Stamps') }}</div>
                            <div class="tabular text-lg leading-snug" dir="ltr">{{ stampsCount }} / {{ stampsRequired }}</div>
                        </div>
                        <div>
                            <div class="text-xs opacity-75">{{ $t('Rewards ready') }}</div>
                            <div class="tabular text-lg leading-snug">{{ rewardsAvailable }}</div>
                        </div>
                    </div>
                    <div class="flex justify-center pb-5">
                        <div class="rounded-2xl bg-white px-3 pb-2 pt-3 text-center">
                            <div v-if="qrSvg" class="h-[128px] w-[128px] [&>svg]:h-full [&>svg]:w-full" v-html="qrSvg" />
                            <svg v-else :viewBox="`-1 -1 ${QR_N + 2} ${QR_N + 2}`" class="h-[128px] w-[128px]" shape-rendering="crispEdges" aria-hidden="true">
                                <rect v-for="([x, y], i) in qrModules" :key="i" :x="x" :y="y" width="1" height="1" fill="#1f2937" />
                                <g v-for="([fx, fy], i) in finders" :key="'f' + i">
                                    <rect :x="fx" :y="fy" width="7" height="7" fill="#1f2937" />
                                    <rect :x="fx + 1" :y="fy + 1" width="5" height="5" fill="#fff" />
                                    <rect :x="fx + 2" :y="fy + 2" width="3" height="3" fill="#1f2937" />
                                </g>
                            </svg>
                            <div class="tabular mt-1 text-xs text-slate-600" dir="ltr">{{ displayCode }}</div>
                        </div>
                    </div>
                </div>
                <img :src="shownStrip" alt="" class="block aspect-[375/123] w-full transition-opacity duration-200" :class="{ 'opacity-80': stripLoading }" draggable="false" />
            </template>
        </div>
    </div>
</template>
