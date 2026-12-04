<script setup>
import DangerButton from '@/Components/DangerButton.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { IconAlertTriangle } from '@tabler/icons-vue';

defineProps({
    show: Boolean,
    title: { type: String, required: true },
    message: { type: String, default: '' },
    confirmLabel: { type: String, default: '' },
    danger: { type: Boolean, default: true },
    processing: Boolean,
});
const emit = defineEmits(['confirm', 'close']);
</script>

<template>
    <Modal :show="show" max-width="md" @close="emit('close')">
        <div class="p-6">
            <div class="flex gap-4">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full" :class="danger ? 'bg-rose-50 text-rose-600' : 'bg-brand-50 text-brand-600'">
                    <IconAlertTriangle class="h-5 w-5" />
                </span>
                <div>
                    <h3 class="text-base font-semibold text-slate-900">{{ title }}</h3>
                    <p v-if="message" class="mt-1 text-sm text-slate-500">{{ message }}</p>
                    <slot />
                </div>
            </div>
            <div class="mt-6 flex justify-end gap-2">
                <SecondaryButton @click="emit('close')">{{ $t('Cancel') }}</SecondaryButton>
                <DangerButton v-if="danger" :disabled="processing" @click="emit('confirm')">{{ confirmLabel || $t('Confirm') }}</DangerButton>
                <PrimaryButton v-else type="button" :loading="processing" @click="emit('confirm')">{{ confirmLabel || $t('Confirm') }}</PrimaryButton>
            </div>
        </div>
    </Modal>
</template>
