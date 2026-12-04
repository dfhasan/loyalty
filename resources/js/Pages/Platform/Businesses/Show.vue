<script setup>
import Badge from '@/Components/ui/Badge.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { IconArrowLeft, IconBan, IconCards, IconGift, IconPlayerPlay, IconStack2, IconUsers } from '@tabler/icons-vue';
import { ref } from 'vue';

const props = defineProps({
    business: { type: Object, required: true },
    stats: { type: Object, required: true },
    employees: { type: Array, required: true },
});

const confirming = ref(false);
const processing = ref(false);

function toggle() {
    processing.value = true;
    const name = props.business.suspended_at ? 'platform.businesses.restore' : 'platform.businesses.suspend';
    router.post(route(name, props.business.id), {}, {
        preserveScroll: true,
        onFinish: () => {
            processing.value = false;
            confirming.value = false;
        },
    });
}

const date = (iso, time = false) => (iso
    ? new Date(iso).toLocaleString(document.documentElement.lang, { year: 'numeric', month: 'short', day: 'numeric', ...(time ? { hour: '2-digit', minute: '2-digit' } : {}), numberingSystem: 'latn' })
    : '—');
const roles = { owner: 'Owner', manager: 'Manager', staff: 'Staff' };
</script>

<template>
    <AdminLayout :title="business.name">
        <Link :href="route('platform.businesses.index')" class="inline-flex items-center gap-1.5 text-sm text-slate-500 hover:text-slate-800">
            <IconArrowLeft class="flip-rtl h-4 w-4" />{{ $t('Businesses') }}
        </Link>

        <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-center gap-4">
                <div class="flex h-14 w-14 items-center justify-center overflow-hidden rounded-xl bg-slate-100 ring-1 ring-slate-900/5">
                    <img v-if="business.logo_url" :src="business.logo_url" alt="" class="h-full w-full object-contain p-1" />
                    <span v-else class="text-xl font-semibold text-slate-500">{{ business.name.charAt(0) }}</span>
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-2xl font-semibold tracking-tight text-slate-900">{{ business.name }}</h1>
                        <Badge :tone="business.suspended_at ? 'amber' : 'green'">{{ business.suspended_at ? $t('Suspended') : $t('Active') }}</Badge>
                    </div>
                    <p class="mt-0.5 text-sm text-slate-500">
                        <span dir="ltr">{{ business.slug }}</span> · {{ $t('Created :date', { date: date(business.created_at) }) }}
                    </p>
                </div>
            </div>

            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold shadow-sm"
                :class="business.suspended_at ? 'bg-emerald-600 text-white hover:bg-emerald-700' : 'bg-white text-rose-700 ring-1 ring-rose-200 hover:bg-rose-50'"
                @click="business.suspended_at ? toggle() : (confirming = true)"
            >
                <component :is="business.suspended_at ? IconPlayerPlay : IconBan" class="h-4 w-4" />
                {{ business.suspended_at ? $t('Restore business') : $t('Suspend business') }}
            </button>
        </div>

        <p v-if="business.suspended_at" class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200">
            {{ $t('Suspended since :date. Its team cannot sign in to the admin, scan cards or take sign-ups. Cards already in wallets keep showing.', { date: date(business.suspended_at, true) }) }}
        </p>

        <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard :label="$t('Customers')" :value="business.customers_count" :icon="IconUsers" />
            <StatCard :label="$t('Cards')" :value="business.cards_count" :icon="IconCards" />
            <StatCard :label="$t('Stamps (30 days)')" :value="stats.stamps_30d" :icon="IconStack2" />
            <StatCard :label="$t('Rewards redeemed (30 days)')" :value="stats.redemptions_30d" :icon="IconGift" />
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
            <section class="overflow-hidden rounded-xl bg-white shadow-card ring-1 ring-slate-900/5">
                <h2 class="border-b border-slate-100 px-5 py-4 text-base font-semibold text-slate-900">{{ $t('Team') }}</h2>
                <ul class="divide-y divide-slate-100">
                    <li v-for="e in employees" :key="e.id" class="flex items-center gap-3 px-5 py-3 text-sm">
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-medium text-slate-900">{{ e.name }}</div>
                            <div class="truncate text-xs text-slate-500" dir="ltr">{{ e.email }}</div>
                        </div>
                        <Badge tone="slate">{{ $t(roles[e.role] ?? e.role) }}</Badge>
                        <span class="tabular hidden w-32 text-end text-xs text-slate-500 sm:block">{{ e.last_active_at ? date(e.last_active_at, true) : $t('Never active') }}</span>
                    </li>
                </ul>
            </section>

            <section class="rounded-xl bg-white p-5 shadow-card ring-1 ring-slate-900/5">
                <h2 class="text-base font-semibold text-slate-900">{{ $t('Details') }}</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div><dt class="text-slate-500">{{ $t('Owner') }}</dt><dd class="text-slate-900">{{ business.owner?.name ?? '—' }} <span class="block text-xs text-slate-500" dir="ltr">{{ business.owner?.email }}</span></dd></div>
                    <div><dt class="text-slate-500">{{ $t('Contact email') }}</dt><dd class="text-slate-900" dir="ltr">{{ business.contact_email || '—' }}</dd></div>
                    <div><dt class="text-slate-500">{{ $t('Contact phone') }}</dt><dd class="text-slate-900" dir="ltr">{{ business.contact_phone || '—' }}</dd></div>
                    <div><dt class="text-slate-500">{{ $t('Programs') }}</dt><dd class="tabular text-slate-900">{{ business.programs_count }}</dd></div>
                    <div><dt class="text-slate-500">{{ $t('Default language') }}</dt><dd class="text-slate-900">{{ business.default_locale === 'ar' ? 'العربية' : 'English' }}</dd></div>
                    <div><dt class="text-slate-500">{{ $t('Time zone') }}</dt><dd class="text-slate-900" dir="ltr">{{ business.timezone }}</dd></div>
                    <div><dt class="text-slate-500">{{ $t('Last activity') }}</dt><dd class="tabular text-slate-900">{{ date(stats.last_activity_at, true) }}</dd></div>
                </dl>
            </section>
        </div>

        <ConfirmDialog
            :show="confirming"
            :title="$t('Suspend :business?', { business: business.name })"
            :message="$t('The team loses access to the admin and the scanner, and sign-ups close. You can restore it at any time.')"
            :confirm-label="$t('Suspend business')"
            :processing="processing"
            danger
            @confirm="toggle"
            @close="confirming = false"
        />
    </AdminLayout>
</template>
