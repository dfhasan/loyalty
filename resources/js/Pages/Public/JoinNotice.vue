<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { IconCircleCheck, IconMailForward } from '@tabler/icons-vue';

defineProps({
    variant: { type: String, required: true }, // existing | thanks
    business: { type: Object, default: null },
});
</script>

<template>
    <PublicLayout :title="variant === 'existing' ? $t('You already have a card') : $t('Thank you')">
        <div class="mt-10 rounded-2xl bg-white px-6 py-10 text-center shadow-card ring-1 ring-slate-900/5">
            <template v-if="variant === 'existing'">
                <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-brand-50 text-brand-600">
                    <IconMailForward class="h-7 w-7" />
                </span>
                <h1 class="mt-5 text-xl font-semibold tracking-tight text-slate-900">{{ $t('You already have a card') }}</h1>
                <p class="mt-2 text-sm leading-relaxed text-slate-600">
                    {{ $t('These details are already registered with :business. If there is an email address on file, we sent the link to your card there.', { business: business?.name ?? '' }) }}
                </p>
                <p class="mt-3 text-sm leading-relaxed text-slate-500">{{ $t('No email? Ask the staff at the counter to find your card.') }}</p>
            </template>

            <template v-else>
                <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                    <IconCircleCheck class="h-7 w-7" />
                </span>
                <h1 class="mt-5 text-xl font-semibold tracking-tight text-slate-900">{{ $t('Thank you') }}</h1>
                <p class="mt-2 text-sm text-slate-600">{{ $t('We received your details.') }}</p>
            </template>
        </div>
    </PublicLayout>
</template>
