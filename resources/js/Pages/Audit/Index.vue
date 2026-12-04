<script setup>
import DataTable from '@/Components/ui/DataTable.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatDateTime } from '@/lib/format';
import { router } from '@inertiajs/vue3';
import { IconChevronDown } from '@tabler/icons-vue';
import { computed, ref } from 'vue';

const props = defineProps({
    logs: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    groups: { type: Array, default: () => [] },
});

const columns = computed(() => [
    { key: 'created_at', label: 'When' },
    { key: 'action', label: 'Action' },
    { key: 'actor', label: 'By' },
    { key: 'subject', label: 'Record', class: 'hidden md:table-cell' },
    { key: 'changes', label: 'Details' },
]);
const meta = computed(() => ({
    current_page: props.logs.current_page,
    last_page: props.logs.last_page,
    total: props.logs.total,
    from: props.logs.from,
    to: props.logs.to,
}));

function apply(extra) {
    const query = Object.fromEntries(Object.entries({ ...props.filters, ...extra, page: undefined }).filter(([, v]) => v !== '' && v != null));
    router.get(route('audit.index'), query, { preserveState: true, preserveScroll: true, replace: true });
}

const open = ref(new Set());
const toggle = (id) => {
    const next = new Set(open.value);
    next.has(id) ? next.delete(id) : next.add(id);
    open.value = next;
};
const control = 'rounded-lg border-slate-300 py-2 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
</script>

<template>
    <AdminLayout :title="$t('Audit log')">
        <PageHeader :title="$t('Audit log')" :description="$t('Every change made in your business, who made it and when. Read only.')" />

        <DataTable :rows="logs.data" :columns="columns.map((c) => ({ ...c, label: $t(c.label) }))" :meta="meta" :filters="filters" :empty-title="$t('No activity recorded yet')">
            <template #toolbar>
                <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
                    <select :value="filters.action ?? ''" :class="control" :aria-label="$t('Action')" @change="apply({ action: $event.target.value })">
                        <option value="">{{ $t('All actions') }}</option>
                        <option v-for="g in groups" :key="g" :value="g">{{ g }}</option>
                    </select>
                    <label class="flex items-center gap-2 text-sm text-slate-600">
                        {{ $t('From') }}
                        <input type="date" :value="filters.from ?? ''" dir="ltr" :class="control" @change="apply({ from: $event.target.value })" />
                    </label>
                    <label class="flex items-center gap-2 text-sm text-slate-600">
                        {{ $t('To') }}
                        <input type="date" :value="filters.to ?? ''" dir="ltr" :class="control" @change="apply({ to: $event.target.value })" />
                    </label>
                </div>
            </template>

            <template #cell-created_at="{ value }">
                <span class="tabular text-slate-600">{{ formatDateTime(value) }}</span>
            </template>
            <template #cell-action="{ value }">
                <code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-700" dir="ltr">{{ value }}</code>
            </template>
            <template #cell-actor="{ value }">
                <span :class="value ? 'text-slate-700' : 'text-slate-400'">{{ value || $t('System') }}</span>
            </template>
            <template #cell-changes="{ row }">
                <div v-if="row.changes" class="max-w-md whitespace-normal">
                    <button type="button" class="inline-flex items-center gap-1 text-xs font-medium text-brand-600 hover:text-brand-700" :aria-expanded="open.has(row.id)" @click="toggle(row.id)">
                        {{ open.has(row.id) ? $t('Hide') : $t('Show') }}
                        <IconChevronDown class="h-3.5 w-3.5 transition" :class="{ 'rotate-180': open.has(row.id) }" />
                    </button>
                    <pre v-if="open.has(row.id)" class="mt-2 max-h-64 overflow-auto rounded-lg bg-slate-900 p-3 text-start text-xs leading-relaxed text-slate-100" dir="ltr">{{ JSON.stringify(row.changes, null, 2) }}</pre>
                </div>
                <span v-else class="text-slate-400">—</span>
            </template>
        </DataTable>
    </AdminLayout>
</template>
