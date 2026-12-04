<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    variant: { type: String, default: 'light' }, // light | dark
});

const page = usePage();
const current = computed(() => page.props.locale);
const labels = { en: 'English', ar: 'العربية' };

function switchTo(locale) {
    if (locale === current.value) return;
    router.post(route('locale.update'), { locale }, { preserveScroll: true });
}
</script>

<template>
    <div
        class="inline-flex rounded-lg p-0.5 text-xs font-medium"
        :class="variant === 'dark' ? 'bg-white/10' : 'bg-slate-100'"
        role="group"
        :aria-label="$t('Language')"
    >
        <button
            v-for="locale in page.props.locales"
            :key="locale"
            type="button"
            :lang="locale"
            class="rounded-md px-2.5 py-1 transition"
            :class="[
                locale === current
                    ? variant === 'dark'
                        ? 'bg-white text-slate-900 shadow-sm'
                        : 'bg-white text-slate-900 shadow-sm'
                    : variant === 'dark'
                      ? 'text-white/70 hover:text-white'
                      : 'text-slate-500 hover:text-slate-800',
            ]"
            :aria-pressed="locale === current"
            @click="switchTo(locale)"
        >
            {{ labels[locale] }}
        </button>
    </div>
</template>
