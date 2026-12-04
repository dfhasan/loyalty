<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ status: String });

const form = useForm({});
const submit = () => form.post(route('verification.send'));
const verificationLinkSent = computed(() => props.status === 'verification-link-sent');
</script>

<template>
    <GuestLayout
        :title="$t('Verify Email Address')"
        :subtitle="$t('Thanks for signing up! Before getting started, could you verify your email address by clicking on the link we just emailed to you? If you didn\'t receive the email, we will gladly send you another.')"
    >
        <Head :title="$t('Email Verification')" />

        <div v-if="verificationLinkSent" class="mb-4 rounded-lg bg-emerald-50 p-3 text-sm font-medium text-emerald-700">
            {{ $t('A new verification link has been sent to the email address you provided during registration.') }}
        </div>

        <form class="flex items-center justify-between" @submit.prevent="submit">
            <PrimaryButton :disabled="form.processing">{{ $t('Resend Verification Email') }}</PrimaryButton>
            <Link :href="route('logout')" method="post" as="button" class="text-sm font-medium text-slate-600 hover:text-slate-900">
                {{ $t('Log Out') }}
            </Link>
        </form>
    </GuestLayout>
</template>
