<script setup>
import { IconChevronLeft, IconChevronRight } from '@tabler/icons-vue';

const props = defineProps({
    meta: { type: Object, required: true }, // { current_page, last_page, total, from, to }
});
const emit = defineEmits(['page']);

const go = (page) => {
    if (page >= 1 && page <= props.meta.last_page && page !== props.meta.current_page) emit('page', page);
};
</script>

<template>
    <div class="flex items-center justify-between border-t border-slate-100 px-4 py-3 text-sm text-slate-500">
        <p class="tabular">
            <template v-if="meta.total">{{ $t(':from–:to of :total', { from: meta.from ?? 0, to: meta.to ?? 0, total: meta.total }) }}</template>
        </p>
        <div class="flex items-center gap-1">
            <button
                type="button"
                class="rounded-md p-1.5 hover:bg-slate-100 disabled:opacity-40"
                :disabled="meta.current_page <= 1"
                :aria-label="$t('Previous')"
                @click="go(meta.current_page - 1)"
            >
                <IconChevronLeft class="flip-rtl h-4 w-4" />
            </button>
            <span class="tabular px-2">{{ meta.current_page }} / {{ meta.last_page }}</span>
            <button
                type="button"
                class="rounded-md p-1.5 hover:bg-slate-100 disabled:opacity-40"
                :disabled="meta.current_page >= meta.last_page"
                :aria-label="$t('Next')"
                @click="go(meta.current_page + 1)"
            >
                <IconChevronRight class="flip-rtl h-4 w-4" />
            </button>
        </div>
    </div>
</template>
