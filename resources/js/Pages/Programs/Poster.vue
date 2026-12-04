<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { IconArrowLeft, IconPrinter } from '@tabler/icons-vue';
import { computed } from 'vue';

const props = defineProps({
    program: { type: Object, required: true },
    business: { type: Object, required: true },
    design: { type: Object, required: true },
    join_url: { type: String, required: true },
    qr_svg: { type: String, required: true },
});

const page = usePage();
const pick = (translations) => translations?.[page.props.locale] || translations?.en || Object.values(translations ?? {})[0] || '';
const name = computed(() => pick(props.program.name));
const reward = computed(() => pick(props.program.reward_title));
const print = () => window.print();
</script>

<template>
    <Head :title="$t('Poster') + ' · ' + name" />

    <div class="min-h-screen bg-slate-100 print:bg-white">
        <div class="mx-auto flex max-w-[210mm] items-center justify-between gap-3 px-4 py-4 print:hidden">
            <Link :href="route('programs.edit', program.id)" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 hover:text-slate-900">
                <IconArrowLeft class="flip-rtl h-4 w-4" />{{ $t('Back to program') }}
            </Link>
            <button type="button" class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700" @click="print">
                <IconPrinter class="h-4 w-4" />{{ $t('Print') }}
            </button>
        </div>

        <p v-if="!program.running" class="mx-auto mb-4 max-w-[210mm] rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200 print:hidden">
            {{ $t('This program is not running, so the sign-up page shows it as unavailable.') }}
        </p>

        <!-- A4 sheet -->
        <article class="mx-auto flex aspect-[210/297] w-full max-w-[210mm] flex-col overflow-hidden bg-white shadow-card print:shadow-none">
            <header class="px-[10%] pb-[8%] pt-[10%] text-center" :style="{ background: design.background, color: design.foreground }">
                <img v-if="business.logo_url" :src="business.logo_url" alt="" class="mx-auto mb-6 h-16 max-w-[50%] object-contain" />
                <p class="text-lg font-medium opacity-90">{{ business.name }}</p>
                <h1 class="mt-2 text-4xl font-bold tracking-tight">{{ name }}</h1>
                <p v-if="reward" class="mt-4 text-xl" :style="{ color: design.label }">
                    {{ $tChoice('Collect :count stamp, get :reward|Collect :count stamps, get :reward', program.stamps_required, { reward }) }}
                </p>
            </header>

            <div class="flex flex-1 flex-col items-center justify-center px-[10%] py-8 text-center">
                <p class="text-2xl font-semibold text-slate-900">{{ $t('Scan to get your loyalty card') }}</p>
                <div class="mt-6 w-[55%] rounded-2xl p-4 ring-1 ring-slate-200 [&>svg]:h-auto [&>svg]:w-full" v-html="qr_svg" />
                <p class="mt-5 text-sm text-slate-500">{{ $t('Free. Works with Apple Wallet and Google Wallet.') }}</p>
                <p class="mt-2 break-all text-xs text-slate-400" dir="ltr">{{ join_url }}</p>
            </div>
        </article>
    </div>
</template>

<style>
@media print {
    @page {
        size: A4;
        margin: 0;
    }
}
</style>
