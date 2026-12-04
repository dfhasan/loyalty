<script setup>
import EmptyState from '@/Components/ui/EmptyState.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { IconChartBar } from '@tabler/icons-vue';
</script>

<template>
    <AdminLayout :title="$t('Dashboard')">
        <PageHeader :title="$t('Dashboard')" />
        <div class="rounded-xl bg-white shadow-card ring-1 ring-slate-900/5">
            <EmptyState :icon="IconChartBar" :title="$t('Nothing here yet')" />
        </div>
    </AdminLayout>
</template>
