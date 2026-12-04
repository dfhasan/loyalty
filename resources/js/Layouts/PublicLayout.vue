<script setup>
import LocaleSwitcher from '@/Components/LocaleSwitcher.vue';
import { Head } from '@inertiajs/vue3';

defineProps({
    title: { type: String, default: '' },
    background: { type: String, default: '#f8fafc' },
});
</script>

<template>
    <Head :title="title" />
    <div class="min-h-[100dvh]" :style="{ background }">
        <div class="mx-auto flex min-h-[100dvh] max-w-md flex-col px-5 pb-10 pt-[max(env(safe-area-inset-top),1.25rem)]">
            <div class="flex justify-end">
                <LocaleSwitcher />
            </div>
            <slot />
        </div>
    </div>
</template>
