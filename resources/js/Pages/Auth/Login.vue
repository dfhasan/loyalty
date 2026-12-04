<script setup>
import Checkbox from '@/Components/Checkbox.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps({
    canResetPassword: Boolean,
    status: String,
});

const form = useForm({ email: '', password: '', remember: false });

const submit = () => {
    form.post(route('login'), { onFinish: () => form.reset('password') });
};
</script>

<template>
    <GuestLayout :title="$t('Welcome back')" :subtitle="$t('Sign in to manage your loyalty programs.')">
        <Head :title="$t('Log in')" />

        <div v-if="status" class="mb-4 rounded-lg bg-emerald-50 p-3 text-sm font-medium text-emerald-700">
            {{ status }}
        </div>

        <form class="space-y-5" @submit.prevent="submit">
            <div>
                <InputLabel for="email" :value="$t('Email')" />
                <TextInput id="email" v-model="form.email" type="email" class="mt-1 block w-full" required autofocus autocomplete="username" />
                <InputError class="mt-2" :message="form.errors.email" />
            </div>

            <div>
                <div class="flex items-center justify-between">
                    <InputLabel for="password" :value="$t('Password')" />
                    <Link v-if="canResetPassword" :href="route('password.request')" class="text-sm font-medium text-brand-600 hover:text-brand-700">
                        {{ $t('Forgot your password?') }}
                    </Link>
                </div>
                <TextInput id="password" v-model="form.password" type="password" class="mt-1 block w-full" required autocomplete="current-password" />
                <InputError class="mt-2" :message="form.errors.password" />
            </div>

            <label class="flex items-center">
                <Checkbox v-model:checked="form.remember" name="remember" />
                <span class="ms-2 text-sm text-slate-600">{{ $t('Remember me') }}</span>
            </label>

            <PrimaryButton class="w-full justify-center" :disabled="form.processing">
                {{ $t('Log in') }}
            </PrimaryButton>

            <p class="text-center text-sm text-slate-500">
                {{ $t('New here?') }}
                <Link :href="route('register')" class="font-medium text-brand-600 hover:text-brand-700">{{ $t('Create your business account') }}</Link>
            </p>
        </form>
    </GuestLayout>
</template>
