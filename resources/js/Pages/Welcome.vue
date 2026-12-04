<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import LocaleSwitcher from '@/Components/LocaleSwitcher.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    canLogin: Boolean,
    canRegister: Boolean,
});

const appName = import.meta.env.VITE_APP_NAME || 'Loyalty';

const features = [
    { title: 'Real wallet passes', body: 'Signed Apple Wallet passes and Google Wallet loyalty cards that update themselves.' },
    { title: 'Scan in one tap', body: 'Staff scan the QR code with any phone. Duplicate and fraudulent stamps are blocked.' },
    { title: 'Rewards that notify', body: 'Customers get a lock-screen notification the moment their reward is ready.' },
];
</script>

<template>
    <Head :title="$t('Digital loyalty cards')" />

    <div class="min-h-screen bg-slate-950 text-white">
        <div class="absolute inset-x-0 top-0 h-[480px] bg-[radial-gradient(ellipse_at_top,rgba(99,102,241,.35),transparent_65%)]" />

        <header class="relative mx-auto flex max-w-6xl items-center justify-between px-6 py-6">
            <div class="flex items-center gap-2">
                <ApplicationLogo class="h-8 w-8 text-brand-500" />
                <span class="text-lg font-semibold tracking-tight">{{ appName }}</span>
            </div>
            <nav v-if="canLogin" class="flex items-center gap-3">
                <LocaleSwitcher variant="dark" />
                <template v-if="$page.props.auth.user">
                    <Link :href="route('dashboard')" class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-900 hover:bg-slate-100">{{ $t('Dashboard') }}</Link>
                </template>
                <template v-else>
                    <Link :href="route('login')" class="px-3 py-2 text-sm font-medium text-white/80 hover:text-white">{{ $t('Log in') }}</Link>
                    <Link v-if="canRegister" :href="route('register')" class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-900 hover:bg-slate-100">{{ $t('Get started') }}</Link>
                </template>
            </nav>
        </header>

        <main class="relative mx-auto max-w-6xl px-6 pb-24 pt-16 text-center">
            <h1 class="mx-auto max-w-3xl text-4xl font-semibold tracking-tight sm:text-6xl">
                {{ $t('Loyalty cards that live in your customers\' wallets.') }}
            </h1>
            <p class="mx-auto mt-6 max-w-2xl text-lg text-white/70">
                {{ $t('Digital stamp cards your customers keep in Apple Wallet and Google Wallet.') }}
            </p>
            <div class="mt-10 flex justify-center gap-3">
                <Link v-if="canRegister" :href="route('register')" class="rounded-lg bg-brand-600 px-5 py-3 text-sm font-semibold shadow-lg shadow-brand-600/30 hover:bg-brand-500">{{ $t('Create your business account') }}</Link>
            </div>

            <div class="mt-24 grid gap-6 text-start sm:grid-cols-3">
                <div v-for="f in features" :key="f.title" class="rounded-2xl bg-white/5 p-6 ring-1 ring-white/10">
                    <h3 class="font-semibold">{{ $t(f.title) }}</h3>
                    <p class="mt-2 text-sm text-white/60">{{ $t(f.body) }}</p>
                </div>
            </div>
        </main>
    </div>
</template>
