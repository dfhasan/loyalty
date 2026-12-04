<script setup>
import Badge from '@/Components/ui/Badge.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Link } from '@inertiajs/vue3';
import { IconCards, IconPlus, IconUsers } from '@tabler/icons-vue';

defineProps({
    programs: { type: Array, required: true },
});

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
            <li v-for="program in programs" :key="program.id">
                <Link
                    :href="route('programs.edit', program.id)"
                    class="group block overflow-hidden rounded-xl bg-white shadow-card ring-1 ring-slate-900/5 transition hover:-translate-y-0.5 hover:shadow-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                    :class="{ 'opacity-75': program.status === 'ended' }"
                >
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
            </li>
        </ul>
    </AdminLayout>
</template>
