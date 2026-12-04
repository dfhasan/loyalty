<script setup>
import { IconInbox } from '@tabler/icons-vue';

defineProps({
    title: { type: String, required: true },
    hint: { type: String, default: '' },
    icon: { type: [Object, Function], default: () => IconInbox },
});
</script>

<template>
    <div class="flex flex-col items-center justify-center px-6 py-16 text-center">
        <span class="flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
            <component :is="icon" class="h-6 w-6" />
        </span>
        <h3 class="mt-4 text-sm font-semibold text-slate-900">{{ title }}</h3>
        <p v-if="hint" class="mt-1 max-w-sm text-sm text-slate-500">{{ hint }}</p>
        <div v-if="$slots.default" class="mt-6"><slot /></div>
    </div>
</template>
