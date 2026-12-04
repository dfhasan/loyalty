<script setup>
import EmptyState from '@/Components/ui/EmptyState.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import Skeleton from '@/Components/ui/Skeleton.vue';
import { router } from '@inertiajs/vue3';
import { IconArrowsSort, IconSortAscending, IconSortDescending } from '@tabler/icons-vue';
import { onUnmounted, ref } from 'vue';

/**
 * Server-driven table. Sorting and paging go through the query string
 * (?search=&sort=&dir=&page=) so state survives reloads and links.
 */
const props = defineProps({
    rows: { type: Array, required: true },
    columns: { type: Array, required: true }, // [{ key, label, sortable?, class? }]
    meta: { type: Object, default: null },
    filters: { type: Object, default: () => ({}) }, // current query (search, sort, dir, ...)
    only: { type: Array, default: () => [] }, // Inertia partial reload keys
    emptyTitle: { type: String, default: '' },
    emptyHint: { type: String, default: '' },
    rowKey: { type: String, default: 'id' },
});
const emit = defineEmits(['row-click']);

const loading = ref(false);
const offStart = router.on('start', () => (loading.value = true));
const offFinish = router.on('finish', () => (loading.value = false));
onUnmounted(() => {
    offStart();
    offFinish();
});

function visit(params) {
    router.get(window.location.pathname, { ...props.filters, ...params }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: props.only.length ? props.only : undefined,
    });
}

function sortBy(column) {
    if (!column.sortable) return;
    const dir = props.filters.sort === column.key && props.filters.dir === 'asc' ? 'desc' : 'asc';
    visit({ sort: column.key, dir, page: 1 });
}
</script>

<template>
    <div class="overflow-hidden rounded-xl bg-white shadow-card ring-1 ring-slate-900/5">
        <slot name="toolbar" />
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50/60">
                    <tr>
                        <th
                            v-for="column in columns"
                            :key="column.key"
                            scope="col"
                            class="whitespace-nowrap px-4 py-3 text-start text-xs font-semibold uppercase tracking-wide text-slate-500"
                            :class="column.class"
                        >
                            <button v-if="column.sortable" type="button" class="inline-flex items-center gap-1 hover:text-slate-800" @click="sortBy(column)">
                                {{ column.label }}
                                <IconSortAscending v-if="filters.sort === column.key && filters.dir === 'asc'" class="h-3.5 w-3.5" />
                                <IconSortDescending v-else-if="filters.sort === column.key" class="h-3.5 w-3.5" />
                                <IconArrowsSort v-else class="h-3.5 w-3.5 opacity-40" />
                            </button>
                            <span v-else>{{ column.label }}</span>
                        </th>
                    </tr>
                </thead>
                <tbody v-if="!loading || rows.length" class="divide-y divide-slate-100" :class="{ 'opacity-60 transition-opacity': loading }">
                    <tr
                        v-for="row in rows"
                        :key="row[rowKey]"
                        class="transition-colors hover:bg-slate-50/70"
                        :class="{ 'cursor-pointer': $attrs['onRowClick'] }"
                        @click="emit('row-click', row)"
                    >
                        <td v-for="column in columns" :key="column.key" class="whitespace-nowrap px-4 py-3 text-slate-700" :class="column.class">
                            <slot :name="`cell-${column.key}`" :row="row" :value="row[column.key]">{{ row[column.key] ?? '—' }}</slot>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Skeleton v-if="loading && !rows.length" :cols="columns.length" />
        <EmptyState v-else-if="!rows.length" :title="emptyTitle || $t('Nothing here yet')" :hint="emptyHint">
            <slot name="empty-action" />
        </EmptyState>
        <Pagination v-if="meta && meta.last_page > 1" :meta="meta" @page="(page) => visit({ page })" />
    </div>
</template>
