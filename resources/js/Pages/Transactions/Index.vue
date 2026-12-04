<script setup>
import DataTable from '@/Components/ui/DataTable.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatDateTime, fromNow } from '@/lib/format';
import { Link, router } from '@inertiajs/vue3';
import { IconDownload, IconX } from '@tabler/icons-vue';
import { computed } from 'vue';

const props = defineProps({
    transactions: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    types: { type: Array, required: true },
    programs: { type: Array, default: () => [] },
    employees: { type: Array, default: () => [] },
    canExport: Boolean,
});

const typeMeta = {
    stamp: { label: 'Stamp', cls: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' },
    reward_issued: { label: 'Reward earned', cls: 'bg-brand-50 text-brand-700 ring-brand-600/20' },
    reward_redeemed: { label: 'Reward redeemed', cls: 'bg-sky-50 text-sky-700 ring-sky-600/20' },
    adjustment: { label: 'Adjustment', cls: 'bg-amber-50 text-amber-800 ring-amber-600/20' },
    void: { label: 'Voided', cls: 'bg-rose-50 text-rose-700 ring-rose-600/20' },
};

const columns = computed(() => [
    { key: 'created_at', label: 'When' },
    { key: 'type', label: 'Type' },
    { key: 'customer', label: 'Customer' },
    { key: 'program', label: 'Program', class: 'hidden md:table-cell' },
    ...(props.employees.length ? [{ key: 'employee', label: 'By', class: 'hidden lg:table-cell' }] : []),
    { key: 'note', label: 'Details', class: 'hidden xl:table-cell' },
]);
const meta = computed(() => ({
    current_page: props.transactions.current_page,
    last_page: props.transactions.last_page,
    total: props.transactions.total,
    from: props.transactions.from,
    to: props.transactions.to,
}));

function apply(extra) {
    const query = Object.fromEntries(Object.entries({ ...props.filters, ...extra, page: undefined }).filter(([, v]) => v !== '' && v != null));
    router.get(route('transactions.index'), query, { preserveState: true, preserveScroll: true, replace: true });
}
const active = computed(() => ['type', 'employee', 'program', 'from', 'to'].some((k) => props.filters[k]));
const exportUrl = computed(() => route('transactions.export', Object.fromEntries(Object.entries(props.filters).filter(([, v]) => v))));
const signed = (n) => (n > 0 ? `+${n}` : `${n}`);
const control = 'rounded-lg border-slate-300 py-2 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
</script>

<template>
    <AdminLayout :title="$t('Transactions')">
        <PageHeader
            :title="$t('Transactions')"
            :description="employees.length ? $t('Every stamp, reward and correction, newest first.') : $t('The stamps and rewards you handled.')"
        >
            <template v-if="canExport" #actions>
                <a :href="exportUrl" class="inline-flex items-center gap-2 rounded-lg bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm ring-1 ring-slate-200 hover:bg-slate-50">
                    <IconDownload class="h-4 w-4" />
                    {{ $t('Export CSV') }}
                </a>
            </template>
        </PageHeader>

        <DataTable
            :rows="transactions.data"
            :columns="columns.map((c) => ({ ...c, label: $t(c.label) }))"
            :meta="meta"
            :filters="filters"
            :empty-title="active ? $t('Nothing matches these filters') : $t('No transactions yet')"
            :empty-hint="active ? '' : $t('Stamps appear here as soon as staff scan a card.')"
        >
            <template #toolbar>
                <div class="flex flex-wrap items-end gap-3 border-b border-slate-100 p-4">
                    <select :value="filters.type ?? ''" :class="control" :aria-label="$t('Type')" @change="apply({ type: $event.target.value })">
                        <option value="">{{ $t('All types') }}</option>
                        <option v-for="t in types" :key="t" :value="t">{{ $t(typeMeta[t]?.label ?? t) }}</option>
                    </select>
                    <select :value="filters.program ?? ''" :class="control" :aria-label="$t('Program')" @change="apply({ program: $event.target.value })">
                        <option value="">{{ $t('All programs') }}</option>
                        <option v-for="p in programs" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                    <select v-if="employees.length" :value="filters.employee ?? ''" :class="control" :aria-label="$t('Employee')" @change="apply({ employee: $event.target.value })">
                        <option value="">{{ $t('All staff') }}</option>
                        <option v-for="e in employees" :key="e.id" :value="e.id">{{ e.name }}</option>
                    </select>
                    <label class="flex items-center gap-2 text-sm text-slate-600">
                        {{ $t('From') }}
                        <input type="date" :value="filters.from ?? ''" dir="ltr" :class="control" @change="apply({ from: $event.target.value })" />
                    </label>
                    <label class="flex items-center gap-2 text-sm text-slate-600">
                        {{ $t('To') }}
                        <input type="date" :value="filters.to ?? ''" dir="ltr" :class="control" @change="apply({ to: $event.target.value })" />
                    </label>
                    <button
                        v-if="active"
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-2 text-sm text-slate-500 hover:bg-slate-100 hover:text-slate-700"
                        @click="router.get(route('transactions.index'))"
                    >
                        <IconX class="h-4 w-4" />
                        {{ $t('Clear filters') }}
                    </button>
                    <span class="tabular ms-auto text-xs text-slate-500">{{ $tChoice(':count row|:count rows', transactions.total) }}</span>
                </div>
            </template>

            <template #cell-created_at="{ value }">
                <span class="text-slate-600" :title="formatDateTime(value)">{{ fromNow(value) }}</span>
            </template>
            <template #cell-type="{ row }">
                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset" :class="typeMeta[row.type]?.cls">
                    {{ $t(typeMeta[row.type]?.label ?? row.type) }}
                    <span v-if="row.type === 'adjustment'" class="tabular" dir="ltr">{{ signed(row.quantity) }}</span>
                </span>
            </template>
            <template #cell-customer="{ row }">
                <div v-if="row.customer" class="min-w-0">
                    <Link v-if="row.customer.id" :href="route('customers.show', row.customer.id)" class="font-medium text-slate-900 hover:text-brand-700"><bdi>{{ row.customer.name }}</bdi></Link>
                    <bdi v-else class="font-medium text-slate-900">{{ row.customer.name }}</bdi>
                    <span class="tabular ms-2 text-xs text-slate-400" dir="ltr">{{ row.display_code }}</span>
                </div>
                <span v-else>—</span>
            </template>
            <template #cell-note="{ row }">
                <span class="block max-w-xs truncate text-slate-500" :title="row.note || row.item">{{ row.item || row.note || '—' }}</span>
            </template>
        </DataTable>
    </AdminLayout>
</template>
