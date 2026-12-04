<script setup>
import Badge from '@/Components/ui/Badge.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { IconBuildingStore, IconSearch } from '@tabler/icons-vue';
import { ref, watch } from 'vue';

const props = defineProps({
    businesses: { type: Object, required: true },
    filters: { type: Object, required: true },
    totals: { type: Object, required: true },
});

const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? '');

let timer;
const reload = (extra = {}) => router.get(route('platform.businesses.index'), { search: search.value || undefined, status: status.value || undefined, ...extra }, { preserveState: true, preserveScroll: true, replace: true });
watch(search, () => {
    clearTimeout(timer);
    timer = setTimeout(() => reload(), 300);
});
watch(status, () => reload());

const date = (iso) => (iso ? new Date(iso).toLocaleDateString(document.documentElement.lang, { year: 'numeric', month: 'short', day: 'numeric', numberingSystem: 'latn' }) : '—');
</script>

<template>
    <AdminLayout :title="$t('Businesses')">
        <PageHeader :title="$t('Businesses')" :description="$t(':total businesses on the platform, :suspended suspended.', { total: totals.businesses, suspended: totals.suspended })" />

        <div class="overflow-hidden rounded-xl bg-white shadow-card ring-1 ring-slate-900/5">
            <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
                <div class="relative min-w-[220px] flex-1">
                    <IconSearch class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input v-model="search" type="search" class="w-full rounded-lg border-slate-300 ps-9 text-sm focus:border-brand-500 focus:ring-brand-500" :placeholder="$t('Search by name, slug or email')" />
                </div>
                <select v-model="status" class="rounded-lg border-slate-300 pe-9 text-sm focus:border-brand-500 focus:ring-brand-500" :aria-label="$t('Status')">
                    <option value="">{{ $t('All statuses') }}</option>
                    <option value="active">{{ $t('Active') }}</option>
                    <option value="suspended">{{ $t('Suspended') }}</option>
                </select>
            </div>

            <EmptyState v-if="!businesses.data.length" :icon="IconBuildingStore" :title="$t('No businesses found')" :hint="$t('Try a different search.')" />

            <div v-else class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-xs font-medium text-slate-500">
                        <tr>
                            <th class="px-4 py-3 text-start">{{ $t('Business') }}</th>
                            <th class="px-4 py-3 text-start">{{ $t('Owner') }}</th>
                            <th class="px-4 py-3 text-end">{{ $t('Customers') }}</th>
                            <th class="px-4 py-3 text-end">{{ $t('Cards') }}</th>
                            <th class="px-4 py-3 text-end">{{ $t('Employees') }}</th>
                            <th class="px-4 py-3 text-start">{{ $t('Created') }}</th>
                            <th class="px-4 py-3 text-start">{{ $t('Status') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="b in businesses.data" :key="b.id" class="hover:bg-slate-50">
                            <td class="px-4 py-3">
                                <Link :href="route('platform.businesses.show', b.id)" class="font-medium text-slate-900 hover:text-brand-700">{{ b.name }}</Link>
                                <div class="text-xs text-slate-500" dir="ltr">{{ b.slug }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <template v-if="b.owner">
                                    <div class="text-slate-800">{{ b.owner.name }}</div>
                                    <div class="text-xs text-slate-500" dir="ltr">{{ b.owner.email }}</div>
                                </template>
                                <span v-else class="text-slate-400">—</span>
                            </td>
                            <td class="tabular px-4 py-3 text-end">{{ b.customers_count }}</td>
                            <td class="tabular px-4 py-3 text-end">{{ b.cards_count }}</td>
                            <td class="tabular px-4 py-3 text-end">{{ b.employees_count }}</td>
                            <td class="tabular px-4 py-3 text-slate-600">{{ date(b.created_at) }}</td>
                            <td class="px-4 py-3">
                                <Badge :tone="b.suspended_at ? 'amber' : 'green'">{{ b.suspended_at ? $t('Suspended') : $t('Active') }}</Badge>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination v-if="businesses.last_page > 1" :meta="businesses" @page="(page) => reload({ page })" />
        </div>
    </AdminLayout>
</template>
