<script setup>
import { computed } from 'vue';

const props = defineProps({
    tone: { type: String, default: 'slate' }, // slate | green | red | amber | brand | blue
});

const tones = {
    slate: 'bg-slate-100 text-slate-700 ring-slate-600/10',
    green: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    red: 'bg-rose-50 text-rose-700 ring-rose-600/20',
    amber: 'bg-amber-50 text-amber-800 ring-amber-600/20',
    brand: 'bg-brand-50 text-brand-700 ring-brand-600/20',
    blue: 'bg-sky-50 text-sky-700 ring-sky-600/20',
};
const cls = computed(() => tones[props.tone] ?? tones.slate);
</script>

<template>
    <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset" :class="cls">
        <slot />
    </span>
</template>
