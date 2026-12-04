<script setup>
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';

defineProps({
    mustVerifyEmail: Boolean,
    status: String,
});
</script>

<template>
    <AdminLayout :title="$t('Profile')">
        <PageHeader :title="$t('Profile')" :description="$t('Manage your personal account.')" />

        <div class="space-y-6">
            <div class="rounded-xl bg-white p-6 shadow-card ring-1 ring-slate-900/5 sm:p-8">
                <UpdateProfileInformationForm :must-verify-email="mustVerifyEmail" :status="status" class="max-w-xl" />
            </div>
            <div class="rounded-xl bg-white p-6 shadow-card ring-1 ring-slate-900/5 sm:p-8">
                <UpdatePasswordForm class="max-w-xl" />
            </div>
            <div class="rounded-xl bg-white p-6 shadow-card ring-1 ring-slate-900/5 sm:p-8">
                <DeleteUserForm class="max-w-xl" />
            </div>
        </div>
    </AdminLayout>
</template>
