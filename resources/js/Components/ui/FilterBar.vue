<script setup>
import { router } from '@inertiajs/vue3';
import { IconSearch, IconX } from '@tabler/icons-vue';
import { ref, watch } from 'vue';

/** Search box + optional filter slots; debounced query-string navigation. */
const props = defineProps({
    filters: { type: Object, default: () => ({}) },
    placeholder: { type: String, default: '' },
    only: { type: Array, default: () => [] },
});

const search = ref(props.filters.search ?? '');
let timer;

function apply(extra = {}) {
    router.get(window.location.pathname, { ...props.filters, search: search.value || undefined, page: 1, ...extra }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: props.only.length ? props.only : undefined,
    });
}

watch(search, () => {
    clearTimeout(timer);
    timer = setTimeout(() => apply(), 300);
});

defineExpose({ apply });
</script>

<template>
    <div class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row sm:items-center">
        <div class="relative flex-1">
            <IconSearch class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input
                v-model="search"
                type="search"
                :placeholder="placeholder || $t('Search…')"
                class="w-full rounded-lg border-slate-300 ps-9 text-sm shadow-sm placeholder:text-slate-400 focus:border-brand-500 focus:ring-brand-500"
            />
            <button v-if="search" type="button" class="absolute end-2 top-1/2 -translate-y-1/2 rounded p-1 text-slate-400 hover:text-slate-600" :aria-label="$t('Clear')" @click="search = ''">
                <IconX class="h-3.5 w-3.5" />
            </button>
        </div>
        <div v-if="$slots.default" class="flex flex-wrap items-center gap-2">
            <slot :apply="apply" />
        </div>
    </div>
</template>
