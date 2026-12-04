<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import LocaleSwitcher from '@/Components/LocaleSwitcher.vue';
import { Link } from '@inertiajs/vue3';

defineProps({
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
});

const appName = import.meta.env.VITE_APP_NAME || 'Loyalty';
</script>

<template>
    <div class="grid min-h-screen lg:grid-cols-2">
        <!-- Form side -->
        <div class="flex flex-col px-6 py-8 sm:px-12">
            <div class="flex items-center justify-between">
                <Link href="/" class="flex items-center gap-2 text-slate-900">
                    <ApplicationLogo class="h-8 w-8 text-brand-600" />
                    <span class="text-lg font-semibold tracking-tight">{{ appName }}</span>
                </Link>
                <LocaleSwitcher />
            </div>

            <div class="mx-auto flex w-full max-w-sm flex-1 flex-col justify-center py-12">
                <h1 v-if="title" class="text-2xl font-semibold tracking-tight text-slate-900">{{ title }}</h1>
                <p v-if="subtitle" class="mt-2 text-sm text-slate-500">{{ subtitle }}</p>
                <div class="mt-8">
                    <slot />
                </div>
            </div>
        </div>

        <!-- Brand side -->
        <div class="relative hidden overflow-hidden bg-slate-950 lg:block">
            <div class="absolute inset-0 bg-[radial-gradient(ellipse_at_top,rgba(99,102,241,.35),transparent_60%)]" />
            <div class="relative flex h-full flex-col items-center justify-center p-12">
                <!-- Decorative sample card -->
                <div class="w-80 rotate-[-4deg] rounded-2xl bg-gradient-to-br from-rose-400 to-rose-600 p-5 text-white shadow-pass">
                    <div class="flex items-center justify-between text-sm font-semibold">
                        <span>Lumière Salon</span>
                        <span class="rounded-full bg-white/20 px-2 py-0.5 text-[10px] uppercase tracking-wider">{{ $t('Ready') }} 1</span>
                    </div>
                    <div class="mt-6 flex gap-3">
                        <span v-for="n in 3" :key="n" class="flex h-11 w-11 items-center justify-center rounded-full bg-white text-rose-500 shadow">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M5 12l5 5L20 7" /></svg>
                        </span>
                        <span class="flex h-11 w-11 items-center justify-center rounded-full ring-2 ring-white/60">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 12v9H4v-9M2 7h20v5H2zM12 21V7M12 7H7.5a2.5 2.5 0 010-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 000-5C13 2 12 7 12 7z" /></svg>
                        </span>
                    </div>
                    <div class="mt-6 grid grid-cols-2 text-xs">
                        <div>
                            <div class="uppercase tracking-wider text-white/70">{{ $t('Stamps') }}</div>
                            <div class="tabular mt-0.5 text-base font-semibold">3 / 4</div>
                        </div>
                        <div>
                            <div class="uppercase tracking-wider text-white/70">{{ $t('Reward') }}</div>
                            <div class="mt-0.5 text-base font-semibold">{{ $t('Free blow-dry') }}</div>
                        </div>
                    </div>
                </div>
                <p class="mt-12 max-w-sm text-center text-lg font-medium text-white">
                    {{ $t('Digital stamp cards your customers keep in Apple Wallet and Google Wallet.') }}
                </p>
            </div>
        </div>
    </div>
</template>
