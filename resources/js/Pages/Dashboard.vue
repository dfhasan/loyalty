<script setup>
import BarChart from '@/Components/charts/BarChart.vue';
import LineChart from '@/Components/charts/LineChart.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatDate, fromNow } from '@/lib/format';
import { Link, router, usePage } from '@inertiajs/vue3';
import { IconChartBar, IconCreditCard, IconGift, IconStack2, IconTable, IconUsers } from '@tabler/icons-vue';
import { computed, onUnmounted, ref } from 'vue';

const props = defineProps({
    period: { type: Number, required: true },
    periods: { type: Array, required: true },
    stats: { type: Object, default: null },
});

const page = usePage();
const canSeeCustomers = computed(() => !!page.props.auth?.abilities?.manageCustomers);

// Skeletons while a new period loads.
const loading = ref(false);
const offStart = router.on('start', (e) => { if (e.detail.visit.only?.includes('stats')) loading.value = true; });
const offFinish = router.on('finish', () => (loading.value = false));
onUnmounted(() => { offStart(); offFinish(); });

const choose = (days) => router.get(route('dashboard'), { period: days }, { only: ['stats', 'period'], preserveState: true, preserveScroll: true, replace: true });

const day = (d) => `${d}T12:00:00`;
const lineLabels = computed(() => props.stats?.stamps_per_day.map((p) => formatDate(day(p.date), { day: 'numeric', month: 'short' })) ?? []);
const fullDates = computed(() => props.stats?.stamps_per_day.map((p) => formatDate(day(p.date), { weekday: 'short', day: 'numeric', month: 'short' })) ?? []);
const stampValues = computed(() => props.stats?.stamps_per_day.map((p) => p.count) ?? []);

// Rewards: weekly buckets for 30/90 days so bars stay readable; daily for 7 days.
const rewardBuckets = computed(() => {
    const rows = props.stats?.rewards ?? [];
    const size = props.period <= 7 ? 1 : 7;
    const out = [];
    for (let i = rows.length; i > 0; i -= size) {
        const chunk = rows.slice(Math.max(0, i - size), i);
        out.unshift({
            from: chunk[0].date,
            to: chunk[chunk.length - 1].date,
            issued: chunk.reduce((a, r) => a + r.issued, 0),
            redeemed: chunk.reduce((a, r) => a + r.redeemed, 0),
        });
    }
    return out;
});
const short = (d) => formatDate(day(d), { day: 'numeric', month: 'short' });
const rewardLabels = computed(() => rewardBuckets.value.map((b) => short(b.from)));
const rewardTitles = computed(() => rewardBuckets.value.map((b) => (b.from === b.to
    ? formatDate(day(b.from), { weekday: 'short', day: 'numeric', month: 'short' })
    : `${short(b.from)} – ${short(b.to)}`)));
const showRewardTable = ref(false);

const totalStamps = computed(() => stampValues.value.reduce((a, b) => a + b, 0));
const typeMeta = {
    stamp: { label: 'Stamp', dot: 'bg-emerald-500' },
    reward_redeemed: { label: 'Reward redeemed', dot: 'bg-sky-500' },
    adjustment: { label: 'Adjustment', dot: 'bg-amber-500' },
};
const card = 'rounded-xl bg-white p-5 shadow-card ring-1 ring-slate-900/5';
</script>

<template>
    <AdminLayout :title="$t('Dashboard')">
        <PageHeader :title="$t('Dashboard')" :description="page.props.auth?.business?.name ?? ''">
            <template v-if="stats" #actions>
                <div class="flex rounded-lg bg-white p-0.5 shadow-sm ring-1 ring-slate-900/5" role="radiogroup" :aria-label="$t('Period')">
                    <button
                        v-for="days in periods"
                        :key="days"
                        type="button"
                        role="radio"
                        :aria-checked="period === days"
                        class="rounded-md px-3 py-1.5 text-sm font-medium transition"
                        :class="period === days ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900'"
                        @click="choose(days)"
                    >{{ $t(':days days', { days }) }}</button>
                </div>
            </template>
        </PageHeader>

        <div v-if="!stats" class="rounded-xl bg-white shadow-card ring-1 ring-slate-900/5">
            <EmptyState :icon="IconChartBar" :title="$t('Nothing here yet')" />
        </div>

        <template v-else>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard :label="$t('Customers')" :value="stats.kpis.customers" :delta="stats.kpis.deltas.customers" :icon="IconUsers" :loading="loading" />
                <StatCard :label="$t('Active cards')" :value="stats.kpis.active_cards" :icon="IconCreditCard" :loading="loading" />
                <StatCard :label="$t('Stamps')" :value="stats.kpis.stamps" :delta="stats.kpis.deltas.stamps" :icon="IconStack2" :loading="loading" />
                <StatCard :label="$t('Rewards redeemed')" :value="stats.kpis.rewards_redeemed" :delta="stats.kpis.deltas.rewards_redeemed" :icon="IconGift" :loading="loading" />
            </div>
            <p v-if="stats.kpis.deltas.customers !== null" class="mt-2 text-xs text-slate-400">{{ $t('Customer change compares new sign-ups with the previous period.') }}</p>

            <div class="mt-6 grid gap-6 xl:grid-cols-5">
                <section :class="[card, 'xl:col-span-3']">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 class="text-sm font-semibold text-slate-900">{{ $t('Stamps per day') }}</h2>
                        <span class="tabular text-xs text-slate-500">{{ $tChoice(':count stamp|:count stamps', totalStamps) }}</span>
                    </div>
                    <div class="mt-4">
                        <div v-if="loading" class="h-[260px] animate-pulse rounded-lg bg-slate-50" />
                        <LineChart v-else :labels="lineLabels" :values="stampValues" :series-label="$t('Stamps')" :tooltip-titles="fullDates" />
                    </div>
                </section>

                <section :class="[card, 'xl:col-span-2']">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 class="text-sm font-semibold text-slate-900">{{ $t('Rewards issued vs redeemed') }}</h2>
                        <button type="button" class="inline-flex items-center gap-1 text-xs font-medium text-slate-500 hover:text-slate-800" :aria-pressed="showRewardTable" @click="showRewardTable = !showRewardTable">
                            <IconTable class="h-3.5 w-3.5" />
                            {{ showRewardTable ? $t('Show chart') : $t('Show table') }}
                        </button>
                    </div>
                    <div class="mt-4">
                        <div v-if="loading" class="h-[284px] animate-pulse rounded-lg bg-slate-50" />
                        <div v-else-if="showRewardTable" class="max-h-[284px] overflow-y-auto">
                            <table class="w-full text-sm">
                                <thead class="sticky top-0 bg-white text-xs text-slate-500">
                                    <tr>
                                        <th class="py-1.5 text-start font-medium">{{ $t('Period') }}</th>
                                        <th class="py-1.5 text-end font-medium">{{ $t('Issued') }}</th>
                                        <th class="py-1.5 text-end font-medium">{{ $t('Redeemed') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="(b, i) in rewardBuckets" :key="b.from">
                                        <td class="py-1.5 text-slate-600">{{ rewardTitles[i] }}</td>
                                        <td class="tabular py-1.5 text-end text-slate-900">{{ b.issued }}</td>
                                        <td class="tabular py-1.5 text-end text-slate-900">{{ b.redeemed }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <BarChart
                            v-else
                            :labels="rewardLabels"
                            :tooltip-titles="rewardTitles"
                            :series="[
                                { label: $t('Issued'), values: rewardBuckets.map((b) => b.issued) },
                                { label: $t('Redeemed'), values: rewardBuckets.map((b) => b.redeemed) },
                            ]"
                        />
                    </div>
                </section>
            </div>

            <div class="mt-6 grid gap-6 xl:grid-cols-5">
                <section :class="[card, 'xl:col-span-3']">
                    <h2 class="text-sm font-semibold text-slate-900">{{ $t('Top programs') }}</h2>
                    <table v-if="stats.top_programs.length" class="mt-3 w-full text-sm">
                        <thead class="text-xs text-slate-500">
                            <tr>
                                <th class="py-2 text-start font-medium">{{ $t('Program') }}</th>
                                <th class="py-2 text-end font-medium">{{ $t('Stamps') }}</th>
                                <th class="py-2 text-end font-medium">{{ $t('Redeemed') }}</th>
                                <th class="hidden w-1/3 py-2 sm:table-cell" />
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="p in stats.top_programs" :key="p.id">
                                <td class="py-2.5 font-medium text-slate-800">{{ p.name }}</td>
                                <td class="tabular py-2.5 text-end text-slate-900">{{ p.stamps }}</td>
                                <td class="tabular py-2.5 text-end text-slate-900">{{ p.redemptions }}</td>
                                <td class="hidden py-2.5 ps-4 sm:table-cell">
                                    <div class="h-1.5 rounded-full bg-slate-100">
                                        <div class="h-1.5 rounded-full" :style="{ background: 'var(--chart-series-1)', width: `${Math.max(4, (p.stamps / Math.max(1, stats.top_programs[0].stamps)) * 100)}%` }" />
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="mt-3 text-sm text-slate-500">{{ $t('No stamps in this period yet.') }}</p>
                </section>

                <section :class="[card, 'xl:col-span-2']">
                    <h2 class="text-sm font-semibold text-slate-900">{{ $t('Recent activity') }}</h2>
                    <ul v-if="stats.recent.length" class="mt-3 space-y-3">
                        <li v-for="(r, i) in stats.recent" :key="i" class="flex items-start gap-3 text-sm">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full" :class="typeMeta[r.type]?.dot ?? 'bg-slate-400'" />
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-slate-800">
                                    <Link v-if="canSeeCustomers && r.customer_id" :href="route('customers.show', r.customer_id)" class="font-medium hover:text-brand-700"><bdi>{{ r.customer }}</bdi></Link>
                                    <bdi v-else class="font-medium">{{ r.customer }}</bdi>
                                    <span class="text-slate-500"> · {{ $t(typeMeta[r.type]?.label ?? r.type) }}</span>
                                </p>
                                <p class="text-xs text-slate-400">{{ fromNow(r.at) }}<template v-if="r.employee"> · <bdi>{{ r.employee }}</bdi></template></p>
                            </div>
                        </li>
                    </ul>
                    <p v-else class="mt-3 text-sm text-slate-500">{{ $t('Stamps appear here as soon as staff scan a card.') }}</p>
                </section>
            </div>
        </template>
    </AdminLayout>
</template>
