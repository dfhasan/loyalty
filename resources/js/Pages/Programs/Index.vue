<script setup>
import Badge from '@/Components/ui/Badge.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { IconCards, IconCheck, IconLink, IconPlus, IconPrinter, IconUsers } from '@tabler/icons-vue';
import { ref } from 'vue';

defineProps({
    programs: { type: Array, required: true },
});

const page = usePage();
const copied = ref(null);

// The public sign-up page customers reach from the poster QR.
const joinUrl = (program) => route('join.show', { business: page.props.auth.business.slug, program: program.id });

async function copyJoinLink(program) {
    try {
        await navigator.clipboard.writeText(joinUrl(program));
        copied.value = program.id;
        setTimeout(() => (copied.value = null), 2000);
    } catch {
        window.prompt('', joinUrl(program));
    }
}

const statusTone = { active: 'green', paused: 'slate', scheduled: 'blue', ended: 'amber' };
const statusLabel = { active: 'Active', paused: 'Paused', scheduled: 'Scheduled', ended: 'Ended' };

// A representative strip for each tile: a card a little past halfway.
const stripFor = (program) => route('img.preview-strip', {
    program: program.id,
    stamps: Math.max(1, Math.round(program.stamps_required * 0.6)),
    scale: 2,
});
</script>

<template>
    <AdminLayout :title="$t('Programs')">
        <PageHeader :title="$t('Programs')" :description="$t('Each program is one stamp card: what earns a stamp, and what the reward is.')">
            <template #actions>
                <Link
                    :href="route('programs.create')"
                    class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                >
                    <IconPlus class="h-4 w-4" />
                    {{ $t('New program') }}
                </Link>
            </template>
        </PageHeader>

        <div v-if="!programs.length" class="rounded-xl bg-white shadow-card ring-1 ring-slate-900/5">
            <EmptyState :icon="IconCards" :title="$t('No programs yet')" :hint="$t('Create your first stamp card. Customers can join as soon as it is active.')">
                <Link :href="route('programs.create')" class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">
                    <IconPlus class="h-4 w-4" />
                    {{ $t('New program') }}
                </Link>
            </EmptyState>
        </div>

        <ul v-else class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
            <li
                v-for="program in programs"
                :key="program.id"
                class="overflow-hidden rounded-xl bg-white shadow-card ring-1 ring-slate-900/5 transition hover:-translate-y-0.5 hover:shadow-lg"
                :class="{ 'opacity-75': program.status === 'ended' }"
            >
                <Link :href="route('programs.edit', program.id)" class="group block focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand-500">
                    <div class="relative" :style="{ background: program.design.background }">
                        <img :src="stripFor(program)" alt="" class="block aspect-[375/123] w-full" loading="lazy" />
                        <span class="absolute end-3 top-3">
                            <Badge :tone="statusTone[program.status]">{{ $t(statusLabel[program.status]) }}</Badge>
                        </span>
                    </div>
                    <div class="p-5">
                        <h2 class="truncate text-base font-semibold text-slate-900 group-hover:text-brand-700">{{ program.name }}</h2>
                        <p class="mt-0.5 truncate text-sm text-slate-500">
                            {{ $tChoice(':count stamp|:count stamps', program.stamps_required) }} → {{ program.reward_title }}
                        </p>
                        <div class="mt-4 flex items-center justify-between text-xs text-slate-500">
                            <span class="inline-flex items-center gap-1.5">
                                <IconUsers class="h-4 w-4 text-slate-400" />
                                <span class="tabular">{{ $tChoice(':count card|:count cards', program.cards_count) }}</span>
                            </span>
                            <span v-if="program.ends_at" class="tabular">{{ $t('Ends :date', { date: program.ends_at }) }}</span>
                        </div>
                    </div>
                </Link>
                <div class="flex border-t border-slate-100 text-xs font-medium text-slate-600">
                    <a :href="route('programs.poster', program.id)" target="_blank" class="inline-flex flex-1 items-center justify-center gap-1.5 py-2.5 hover:bg-slate-50 hover:text-slate-900">
                        <IconPrinter class="h-4 w-4" />{{ $t('Print poster') }}
                    </a>
                    <button type="button" class="inline-flex flex-1 items-center justify-center gap-1.5 border-s border-slate-100 py-2.5 hover:bg-slate-50 hover:text-slate-900" @click="copyJoinLink(program)">
                        <component :is="copied === program.id ? IconCheck : IconLink" class="h-4 w-4" :class="{ 'text-emerald-600': copied === program.id }" />
                        <span aria-live="polite">{{ copied === program.id ? $t('Sign-up link copied') : $t('Copy sign-up link') }}</span>
                    </button>
                </div>
            </li>
        </ul>
    </AdminLayout>
</template>
