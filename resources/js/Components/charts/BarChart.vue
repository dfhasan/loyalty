<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import { Bar } from 'vue-chartjs';
import { baseOptions, chartTokens } from './chartSetup';

/**
 * Grouped bars for up to two series (categorical slots 1–2 in fixed order). A legend is always shown
 * above the plot for two series, since identity must not rest on colour alone.
 */
const props = defineProps({
    labels: { type: Array, required: true },
    series: { type: Array, required: true }, // [{ label, values }]
    tooltipTitles: { type: Array, default: null },
    height: { type: Number, default: 260 },
});

const tokens = ref(null);
onMounted(() => (tokens.value = chartTokens()));
const rtl = computed(() => usePage().props.dir === 'rtl');
const colors = computed(() => tokens.value?.series ?? ['#257de0', '#f47230']);

const data = computed(() => ({
    labels: props.labels,
    datasets: props.series.map((s, i) => ({
        label: s.label,
        data: s.values,
        backgroundColor: colors.value[i],
        hoverBackgroundColor: colors.value[i],
        borderRadius: { topLeft: 4, topRight: 4 },
        borderSkipped: 'bottom',
        // 2px surface gap between neighbouring bars.
        borderColor: tokens.value?.surface ?? '#fff',
        borderWidth: { left: 1, right: 1 },
        maxBarThickness: 14,
        categoryPercentage: 0.7,
        barPercentage: 0.9,
    })),
}));

const options = computed(() => {
    if (!tokens.value) return {};
    const o = baseOptions(tokens.value, rtl.value);
    if (props.tooltipTitles) {
        o.plugins.tooltip.callbacks = { title: (items) => props.tooltipTitles[items[0].dataIndex] };
    }
    return o;
});
</script>

<template>
    <div>
        <ul class="mb-3 flex flex-wrap gap-4 text-xs text-slate-600">
            <li v-for="(s, i) in series" :key="s.label" class="inline-flex items-center gap-1.5">
                <span class="h-2.5 w-2.5 rounded-sm" :style="{ background: colors[i] }" />
                {{ s.label }}
                <span class="tabular font-semibold text-slate-900">{{ s.values.reduce((a, b) => a + b, 0) }}</span>
            </li>
        </ul>
        <div :style="{ height: `${height}px` }">
            <Bar v-if="tokens" :data="data" :options="options" role="img" :aria-label="series.map((s) => s.label).join(', ')" />
        </div>
    </div>
</template>
