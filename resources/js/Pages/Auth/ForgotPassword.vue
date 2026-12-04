<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps({ status: String });

const form = useForm({ email: '' });

const submit = () => form.post(route('password.email'));
</script>

<template>
    <GuestLayout
        :title="$t('Forgot your password?')"
        :subtitle="$t('No problem. Just let us know your email address and we will email you a password reset link that will allow you to choose a new one.')"
    >
        <Head :title="$t('Forgot Password')" />

        <div v-if="status" class="mb-4 rounded-lg bg-emerald-50 p-3 text-sm font-medium text-emerald-700">{{ status }}</div>

        <form class="space-y-5" @submit.prevent="submit">
            <div>
                <InputLabel for="email" :value="$t('Email')" />
                <TextInput id="email" v-model="form.email" type="email" class="mt-1 block w-full" required autofocus autocomplete="username" />
                <InputError class="mt-2" :message="form.errors.email" />
            </div>

            <PrimaryButton class="w-full justify-center" :disabled="form.processing">
                {{ $t('Email Password Reset Link') }}
            </PrimaryButton>

            <p class="text-center text-sm">
                <Link :href="route('login')" class="font-medium text-brand-600 hover:text-brand-700">{{ $t('Log in') }}</Link>
            </p>
        </form>
    </GuestLayout>
</template>
