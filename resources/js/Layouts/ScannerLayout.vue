<script setup>
import Toast from '@/Components/ui/Toast.vue';
import { Head, Link } from '@inertiajs/vue3';
import { IconArrowLeft } from '@tabler/icons-vue';

defineProps({ title: { type: String, default: '' } });
</script>

<template>
    <Head :title="title">
        <link rel="manifest" href="/manifest.webmanifest" />
        <link rel="apple-touch-icon" href="/icons/scanner-192.png" />
        <meta name="theme-color" content="#020617" />
        <meta name="apple-mobile-web-app-capable" content="yes" />
    </Head>
    <div class="flex min-h-[100dvh] flex-col bg-slate-950 text-white">
        <header class="flex items-center justify-between px-4 pb-2 pt-[max(env(safe-area-inset-top),0.75rem)]">
            <Link :href="route('dashboard')" class="flex items-center gap-1.5 rounded-lg px-2 py-2 text-sm font-medium text-white/70 hover:text-white">
                <IconArrowLeft class="flip-rtl h-5 w-5" />
                {{ $t('Dashboard') }}
            </Link>
            <slot name="header" />
        </header>
        <main class="flex flex-1 flex-col">
            <slot />
        </main>
        <Toast />
    </div>
</template>
