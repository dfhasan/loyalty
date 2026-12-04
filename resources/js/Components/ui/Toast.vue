<script setup>
import { useToast } from '@/Composables/useToast';
import { router, usePage } from '@inertiajs/vue3';
import { IconAlertTriangle, IconCircleCheck, IconCircleX, IconX } from '@tabler/icons-vue';
import { onMounted, onUnmounted } from 'vue';

const toast = useToast();
const page = usePage();

function showFlash(flash) {
    if (!flash) return;
    toast.success(flash.success);
    toast.error(flash.error);
    toast.warning(flash.warning);
}

let off;
onMounted(() => {
    showFlash(page.props.flash);
    off = router.on('success', (event) => showFlash(event.detail.page.props.flash));
});
onUnmounted(() => off?.());

const styles = {
    success: { icon: IconCircleCheck, cls: 'text-emerald-500' },
    error: { icon: IconCircleX, cls: 'text-rose-500' },
    warning: { icon: IconAlertTriangle, cls: 'text-amber-500' },
};
</script>

<template>
    <div aria-live="polite" class="pointer-events-none fixed inset-x-0 bottom-0 z-[60] flex flex-col items-center gap-2 p-4 sm:bottom-auto sm:top-0 sm:items-end">
        <TransitionGroup
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="translate-y-2 opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="opacity-0"
        >
            <div
                v-for="t in toast.items"
                :key="t.id"
                class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-xl bg-white p-4 shadow-lg ring-1 ring-slate-900/5"
                role="status"
            >
                <component :is="styles[t.type].icon" class="h-5 w-5 shrink-0" :class="styles[t.type].cls" />
                <p class="flex-1 text-sm font-medium text-slate-800">{{ t.message }}</p>
                <button type="button" class="text-slate-400 hover:text-slate-600" :aria-label="$t('Close')" @click="toast.dismiss(t.id)">
                    <IconX class="h-4 w-4" />
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>
