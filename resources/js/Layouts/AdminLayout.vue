<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import LocaleSwitcher from '@/Components/LocaleSwitcher.vue';
import Toast from '@/Components/ui/Toast.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    IconBuildingStore,
    IconChevronDown,
    IconCreditCard,
    IconHistory,
    IconLayoutDashboard,
    IconMenu2,
    IconPalette,
    IconReceipt,
    IconScan,
    IconShieldLock,
    IconUsers,
    IconUsersGroup,
    IconX,
} from '@tabler/icons-vue';
import { computed, ref } from 'vue';

defineProps({ title: { type: String, default: '' } });

const page = usePage();
const drawerOpen = ref(false);
const appName = import.meta.env.VITE_APP_NAME || 'Loyalty';

const abilities = computed(() => page.props.auth?.abilities ?? {});
const business = computed(() => page.props.auth?.business ?? null);

// `ability: null` = visible to every signed-in user. Items whose route is not registered are hidden.
const sections = [
    {
        items: [
            { label: 'Dashboard', route: 'dashboard', icon: IconLayoutDashboard, ability: null },
            { label: 'Scanner', route: 'scanner.index', icon: IconScan, ability: 'scan' },
        ],
    },
    {
        heading: 'Loyalty',
        items: [
            { label: 'Customers', route: 'customers.index', icon: IconUsers, ability: 'manageCustomers' },
            { label: 'Programs', route: 'programs.index', icon: IconCreditCard, ability: 'managePrograms' },
            { label: 'Transactions', route: 'transactions.index', icon: IconReceipt, ability: 'scan' },
        ],
    },
    {
        heading: 'Business',
        items: [
            { label: 'Employees', route: 'employees.index', icon: IconUsersGroup, ability: 'manageEmployees' },
            { label: 'Branding', route: 'branding.edit', icon: IconPalette, ability: 'manageBranding' },
            { label: 'Audit log', route: 'audit.index', icon: IconHistory, ability: 'viewAudit' },
        ],
    },
    {
        heading: 'Platform',
        items: [{ label: 'Businesses', route: 'platform.businesses.index', icon: IconBuildingStore, ability: 'platformAdmin' }],
    },
];

const visibleSections = computed(() =>
    sections
        .map((section) => ({
            ...section,
            items: section.items.filter(
                (item) => route().has(item.route) && (item.ability === null || abilities.value[item.ability]),
            ),
        }))
        .filter((section) => section.items.length),
);

const isActive = (name) => route().current(name) || route().current(name.replace(/\.(index|edit)$/, '.*'));
</script>

<template>
    <Head :title="title" />
    <div class="min-h-screen bg-slate-50">
        <!-- Mobile drawer backdrop -->
        <Transition enter-active-class="transition-opacity" enter-from-class="opacity-0" leave-active-class="transition-opacity" leave-to-class="opacity-0">
            <div v-if="drawerOpen" class="fixed inset-0 z-40 bg-slate-900/50 lg:hidden" @click="drawerOpen = false" />
        </Transition>

        <!-- Sidebar -->
        <aside
            class="fixed inset-y-0 start-0 z-50 flex w-64 flex-col bg-slate-950 text-slate-300 transition-transform duration-200 lg:translate-x-0"
            :class="drawerOpen ? 'translate-x-0' : 'ltr:-translate-x-full rtl:translate-x-full'"
        >
            <div class="flex h-16 items-center justify-between px-5">
                <Link :href="route('dashboard')" class="flex items-center gap-2 text-white">
                    <ApplicationLogo class="h-7 w-7 text-brand-500" />
                    <span class="font-semibold tracking-tight">{{ appName }}</span>
                </Link>
                <button type="button" class="rounded-md p-1 text-slate-400 hover:text-white lg:hidden" :aria-label="$t('Close')" @click="drawerOpen = false">
                    <IconX class="h-5 w-5" />
                </button>
            </div>

            <div v-if="business" class="mx-3 mb-2 rounded-lg bg-white/5 px-3 py-2.5">
                <p class="text-[11px] font-medium uppercase tracking-wider text-slate-500">{{ $t('Business') }}</p>
                <p class="truncate text-sm font-semibold text-white">{{ business.name }}</p>
            </div>

            <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-4">
                <div v-for="(section, i) in visibleSections" :key="i">
                    <p v-if="section.heading" class="mb-2 px-3 text-[11px] font-semibold uppercase tracking-wider text-slate-500">{{ $t(section.heading) }}</p>
                    <ul class="space-y-0.5">
                        <li v-for="item in section.items" :key="item.route">
                            <Link
                                :href="route(item.route)"
                                class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition"
                                :class="isActive(item.route) ? 'bg-white/10 text-white' : 'text-slate-400 hover:bg-white/5 hover:text-white'"
                                @click="drawerOpen = false"
                            >
                                <component :is="item.icon" class="h-5 w-5 shrink-0" :class="isActive(item.route) ? 'text-brand-400' : 'text-slate-500 group-hover:text-slate-300'" />
                                {{ $t(item.label) }}
                            </Link>
                        </li>
                    </ul>
                </div>
            </nav>

            <div class="border-t border-white/5 p-4">
                <LocaleSwitcher variant="dark" />
            </div>
        </aside>

        <!-- Main column -->
        <div class="lg:ps-64">
            <header class="sticky top-0 z-30 flex h-16 items-center gap-4 border-b border-slate-200/70 bg-white/80 px-4 backdrop-blur sm:px-6">
                <button type="button" class="rounded-md p-1.5 text-slate-500 hover:bg-slate-100 lg:hidden" :aria-label="$t('Open menu')" @click="drawerOpen = true">
                    <IconMenu2 class="h-5 w-5" />
                </button>

                <div class="min-w-0 flex-1">
                    <slot name="header" />
                </div>

                <span v-if="abilities.platformAdmin" class="hidden items-center gap-1 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-700 sm:inline-flex">
                    <IconShieldLock class="h-3.5 w-3.5" /> {{ $t('Platform admin') }}
                </span>

                <Dropdown width="48">
                    <template #trigger>
                        <button type="button" class="flex items-center gap-2 rounded-lg p-1.5 text-sm hover:bg-slate-100">
                            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-brand-600 text-xs font-semibold text-white">
                                {{ (page.props.auth.user?.name ?? '?').charAt(0).toUpperCase() }}
                            </span>
                            <span class="hidden max-w-[10rem] truncate font-medium text-slate-700 sm:block">{{ page.props.auth.user?.name }}</span>
                            <IconChevronDown class="h-4 w-4 text-slate-400" />
                        </button>
                    </template>
                    <template #content>
                        <DropdownLink :href="route('profile.edit')">{{ $t('Profile') }}</DropdownLink>
                        <DropdownLink :href="route('logout')" method="post" as="button">{{ $t('Log Out') }}</DropdownLink>
                    </template>
                </Dropdown>
            </header>

            <main class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
                <slot />
            </main>
        </div>

        <Toast />
    </div>
</template>
