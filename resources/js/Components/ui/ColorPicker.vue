<script setup>
import { computed } from 'vue';

const model = defineModel({ type: String, required: true });
defineProps({
    label: { type: String, default: '' },
    id: { type: String, required: true },
});

const valid = computed(() => /^#[0-9A-Fa-f]{6}$/.test(model.value ?? ''));
</script>

<template>
    <div>
        <label v-if="label" :for="id" class="block text-sm font-medium text-slate-700">{{ label }}</label>
        <div class="mt-1 flex items-center gap-2 rounded-lg border border-slate-300 bg-white p-1.5 shadow-sm focus-within:border-brand-500 focus-within:ring-1 focus-within:ring-brand-500">
            <input
                type="color"
                :value="valid ? model : '#000000'"
                class="h-8 w-10 cursor-pointer rounded-md border-0 bg-transparent p-0"
                :aria-label="label"
                @input="model = $event.target.value.toUpperCase()"
            />
            <input
                :id="id"
                v-model="model"
                type="text"
                dir="ltr"
                maxlength="7"
                class="tabular w-full border-0 p-0 text-sm uppercase focus:ring-0"
                :class="valid ? 'text-slate-800' : 'text-rose-600'"
            />
        </div>
    </div>
</template>
