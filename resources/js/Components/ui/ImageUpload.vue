<script setup>
import { IconPhotoUp, IconTrash } from '@tabler/icons-vue';
import { computed, ref } from 'vue';

const model = defineModel({ type: [File, null], default: null });
const props = defineProps({
    label: { type: String, default: '' },
    currentUrl: { type: String, default: null },
    hint: { type: String, default: '' },
    accept: { type: String, default: 'image/png,image/jpeg,image/webp' },
    dark: { type: Boolean, default: false }, // preview on dark background (white logos)
});

const input = ref(null);
const dragging = ref(false);
const preview = computed(() => (model.value ? URL.createObjectURL(model.value) : props.currentUrl));

function pick(files) {
    const file = files?.[0];
    if (file) model.value = file;
}
</script>

<template>
    <div>
        <p v-if="label" class="block text-sm font-medium text-slate-700">{{ label }}</p>
        <div
            class="mt-1 flex items-center gap-4 rounded-xl border-2 border-dashed p-4 transition"
            :class="dragging ? 'border-brand-500 bg-brand-50' : 'border-slate-200'"
            @dragover.prevent="dragging = true"
            @dragleave.prevent="dragging = false"
            @drop.prevent="dragging = false; pick($event.dataTransfer.files)"
        >
            <div class="flex h-16 w-28 shrink-0 items-center justify-center overflow-hidden rounded-lg" :class="dark ? 'bg-slate-800' : 'bg-slate-50'">
                <img v-if="preview" :src="preview" alt="" class="max-h-14 max-w-[6.5rem] object-contain" />
                <IconPhotoUp v-else class="h-6 w-6 text-slate-300" />
            </div>
            <div class="min-w-0 flex-1 text-sm">
                <button type="button" class="font-semibold text-brand-600 hover:text-brand-700" @click="input.click()">{{ $t('Upload an image') }}</button>
                <span class="text-slate-500"> {{ $t('or drag and drop') }}</span>
                <p v-if="hint" class="mt-1 text-xs text-slate-400">{{ hint }}</p>
            </div>
            <button v-if="model" type="button" class="rounded-md p-2 text-slate-400 hover:bg-slate-100 hover:text-rose-600" :aria-label="$t('Remove')" @click="model = null">
                <IconTrash class="h-4 w-4" />
            </button>
            <input ref="input" type="file" class="hidden" :accept="accept" @change="pick($event.target.files)" />
        </div>
    </div>
</template>
