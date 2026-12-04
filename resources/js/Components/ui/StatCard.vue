<script setup>
import { IconArrowDownRight, IconArrowUpRight } from '@tabler/icons-vue';
import { computed } from 'vue';

const props = defineProps({
    label: { type: String, required: true },
    value: { type: [Number, String], default: null },
    delta: { type: Number, default: null }, // percent vs previous period
    icon: { type: [Object, Function], default: null },
    loading: Boolean,
});

const formatted = computed(() =>
    typeof props.value === 'number' ? new Intl.NumberFormat('en-US').format(props.value) : props.value,
);
</script>

<template>
    <div class="rounded-xl bg-white p-5 shadow-card ring-1 ring-slate-900/5">
        <div class="flex items-center justify-between">
            <p class="text-sm font-medium text-slate-500">{{ label }}</p>
            <span v-if="icon" class="flex h-9 w-9 items-center justify-center rounded-lg bg-brand-50 text-brand-600">
                <component :is="icon" class="h-5 w-5" />
            </span>
        </div>
        <div v-if="loading" class="mt-3 h-8 w-24 animate-pulse rounded bg-slate-100" />
        <p v-else class="tabular mt-2 text-3xl font-semibold tracking-tight text-slate-900">{{ formatted ?? '—' }}</p>
        <p v-if="delta !== null && !loading" class="mt-2 inline-flex items-center gap-1 text-xs font-medium" :class="delta >= 0 ? 'text-emerald-600' : 'text-rose-600'">
            <component :is="delta >= 0 ? IconArrowUpRight : IconArrowDownRight" class="h-3.5 w-3.5" />
            <span class="tabular" dir="ltr">{{ delta >= 0 ? '+' : '' }}{{ delta.toFixed(1) }}%</span>
            <span class="font-normal text-slate-400">{{ $t('vs previous period') }}</span>
        </p>
    </div>
</template>
