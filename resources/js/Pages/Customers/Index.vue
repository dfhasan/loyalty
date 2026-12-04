<script setup>
import Badge from '@/Components/ui/Badge.vue';
import DataTable from '@/Components/ui/DataTable.vue';
import FilterBar from '@/Components/ui/FilterBar.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { fromNow } from '@/lib/format';
import { Link, router } from '@inertiajs/vue3';
import { IconGift, IconUserPlus } from '@tabler/icons-vue';
import { computed } from 'vue';

const props = defineProps({
    customers: { type: Object, required: true }, // paginator
    filters: { type: Object, default: () => ({}) },
    programs: { type: Array, default: () => [] },
});

const columns = computed(() => [
    { key: 'name', label: 'Customer', sortable: true },
    { key: 'cards', label: 'Cards' },
    { key: 'last_visit', label: 'Last visit', class: 'hidden md:table-cell' },
    { key: 'created_at', label: 'Joined', sortable: true, class: 'hidden lg:table-cell' },
]);
const meta = computed(() => ({
    current_page: props.customers.current_page,
    last_page: props.customers.last_page,
    total: props.customers.total,
    from: props.customers.from,
    to: props.customers.to,
}));
const statusTone = { active: 'green', suspended: 'red', expired: 'amber' };
const select = 'rounded-lg border-slate-300 py-2 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
</script>

<template>
    <AdminLayout :title="$t('Customers')">
        <PageHeader :title="$t('Customers')" :description="$tChoice(':count customer|:count customers', customers.total)">
            <template #actions>
                <Link
                    :href="route('customers.create')"
                    class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700"
                >
                    <IconUserPlus class="h-4 w-4" />
                    {{ $t('Add customer') }}
                </Link>
            </template>
        </PageHeader>

        <DataTable
            :rows="customers.data"
            :columns="columns.map((c) => ({ ...c, label: $t(c.label) }))"
            :meta="meta"
            :filters="filters"
            :empty-title="filters.search ? $t('No customer matches that search') : $t('No customers yet')"
            :empty-hint="filters.search ? $t('Try part of the name, the phone number in any format, or the code under the QR.') : $t('Customers appear here when they join from your sign-up link or when you add them.')"
            @row-click="(row) => router.visit(route('customers.show', row.id))"
        >
            <template #toolbar>
                <FilterBar v-slot="{ apply }" :filters="filters" :placeholder="$t('Name, phone, email or card code')">
                    <select :value="filters.program ?? ''" :class="select" :aria-label="$t('Program')" @change="apply({ program: $event.target.value || undefined })">
                        <option value="">{{ $t('All programs') }}</option>
                        <option v-for="p in programs" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                    <select :value="filters.status ?? ''" :class="select" :aria-label="$t('Card status')" @change="apply({ status: $event.target.value || undefined })">
                        <option value="">{{ $t('Any status') }}</option>
                        <option value="active">{{ $t('Active') }}</option>
                        <option value="suspended">{{ $t('Suspended') }}</option>
                        <option value="expired">{{ $t('Expired') }}</option>
                    </select>
                </FilterBar>
            </template>

            <template #cell-name="{ row }">
                <div class="flex items-center gap-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-slate-100 text-sm font-semibold text-slate-600">
                        {{ row.name.trim().charAt(0).toUpperCase() }}
                    </span>
                    <div class="min-w-0">
                        <Link :href="route('customers.show', row.id)" class="block truncate font-medium text-slate-900 hover:text-brand-700" @click.stop>{{ row.name }}</Link>
                        <p class="truncate text-xs text-slate-500" dir="ltr">{{ row.phone || row.email }}</p>
                    </div>
                </div>
            </template>
            <template #cell-cards="{ row }">
                <div class="flex flex-wrap gap-1.5">
                    <span
                        v-for="card in row.cards"
                        :key="card.id"
                        class="inline-flex items-center gap-1.5 rounded-full bg-slate-50 px-2 py-0.5 text-xs text-slate-700 ring-1 ring-inset ring-slate-200"
                        :title="card.program"
                    >
                        <span class="h-1.5 w-1.5 rounded-full" :class="{ 'bg-emerald-500': card.status === 'active', 'bg-rose-500': card.status === 'suspended', 'bg-amber-500': card.status === 'expired' }" />
                        <span class="max-w-[8rem] truncate">{{ card.program }}</span>
                        <span class="tabular font-semibold" dir="ltr">{{ card.stamps_count }}/{{ card.stamps_required }}</span>
                        <IconGift v-if="card.rewards_available" class="h-3.5 w-3.5 text-brand-600" />
                    </span>
                    <Badge v-if="!row.cards.length" tone="slate">{{ $t('No card') }}</Badge>
                </div>
            </template>
            <template #cell-last_visit="{ value }">
                <span class="text-slate-500">{{ value ? fromNow(value) : $t('Never') }}</span>
            </template>
            <template #cell-created_at="{ value }">
                <span class="text-slate-500">{{ fromNow(value) }}</span>
            </template>
        </DataTable>
    </AdminLayout>
</template>
