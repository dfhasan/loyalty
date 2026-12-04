<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import { Line } from 'vue-chartjs';
import { baseOptions, chartTokens } from './chartSetup';

/** One series over time: 2px line, soft area, crosshair tooltip. */
const props = defineProps({
    labels: { type: Array, required: true },
    values: { type: Array, required: true },
    seriesLabel: { type: String, required: true },
    tooltipTitles: { type: Array, default: null }, // full dates for the tooltip
    height: { type: Number, default: 260 },
});

const tokens = ref(null);
onMounted(() => (tokens.value = chartTokens()));
const rtl = computed(() => usePage().props.dir === 'rtl');

const data = computed(() => {
    const color = tokens.value?.series[0] ?? '#257de0';
    return {
        labels: props.labels,
        datasets: [{
            label: props.seriesLabel,
            data: props.values,
            borderColor: color,
            borderWidth: 2,
            tension: 0.3,
            fill: true,
            backgroundColor: (ctx) => {
                const { chart } = ctx;
                if (!chart.chartArea) return `${color}22`;
                const g = chart.ctx.createLinearGradient(0, chart.chartArea.top, 0, chart.chartArea.bottom);
                g.addColorStop(0, `${color}33`);
                g.addColorStop(1, `${color}00`);
                return g;
            },
            pointRadius: 0,
            pointHoverRadius: 5,
            pointHoverBorderWidth: 2,
            pointHoverBorderColor: tokens.value?.surface ?? '#fff',
            pointHoverBackgroundColor: color,
            pointHitRadius: 12,
        }],
    };
});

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
    <div :style="{ height: `${height}px` }">
        <Line v-if="tokens" :data="data" :options="options" :aria-label="seriesLabel" role="img" />
    </div>
</template>
