<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

const page = usePage();

const form = useForm({
    business_name: '',
    default_locale: page.props.locale,
    timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('register'), { onFinish: () => form.reset('password', 'password_confirmation') });
};
</script>

<template>
    <GuestLayout :title="$t('Create your business account')" :subtitle="$t('Launch a branded stamp card in minutes.')">
        <Head :title="$t('Register')" />

        <form class="space-y-5" @submit.prevent="submit">
            <div>
                <InputLabel for="business_name" :value="$t('Business name')" />
                <TextInput id="business_name" v-model="form.business_name" type="text" class="mt-1 block w-full" required autofocus autocomplete="organization" />
                <InputError class="mt-2" :message="form.errors.business_name" />
            </div>

            <div>
                <InputLabel :value="$t('Card language for customers')" />
                <div class="mt-1 grid grid-cols-2 gap-2">
                    <label
                        v-for="option in [{ v: 'en', l: 'English' }, { v: 'ar', l: 'العربية' }]"
                        :key="option.v"
                        class="flex cursor-pointer items-center justify-center rounded-lg border px-3 py-2 text-sm font-medium transition"
                        :class="form.default_locale === option.v ? 'border-brand-600 bg-brand-50 text-brand-700' : 'border-slate-300 text-slate-600 hover:border-slate-400'"
                    >
                        <input v-model="form.default_locale" type="radio" :value="option.v" class="sr-only" />
                        {{ option.l }}
                    </label>
                </div>
                <InputError class="mt-2" :message="form.errors.default_locale" />
            </div>

            <div>
                <InputLabel for="name" :value="$t('Your name')" />
                <TextInput id="name" v-model="form.name" type="text" class="mt-1 block w-full" required autocomplete="name" />
                <InputError class="mt-2" :message="form.errors.name" />
            </div>

            <div>
                <InputLabel for="email" :value="$t('Email')" />
                <TextInput id="email" v-model="form.email" type="email" class="mt-1 block w-full" required autocomplete="username" />
                <InputError class="mt-2" :message="form.errors.email" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <InputLabel for="password" :value="$t('Password')" />
                    <TextInput id="password" v-model="form.password" type="password" class="mt-1 block w-full" required autocomplete="new-password" />
                    <InputError class="mt-2" :message="form.errors.password" />
                </div>
                <div>
                    <InputLabel for="password_confirmation" :value="$t('Confirm Password')" />
                    <TextInput id="password_confirmation" v-model="form.password_confirmation" type="password" class="mt-1 block w-full" required autocomplete="new-password" />
                    <InputError class="mt-2" :message="form.errors.password_confirmation" />
                </div>
            </div>

            <PrimaryButton class="w-full justify-center" :disabled="form.processing">
                {{ $t('Create account') }}
            </PrimaryButton>

            <p class="text-center text-sm text-slate-500">
                <Link :href="route('login')" class="font-medium text-brand-600 hover:text-brand-700">{{ $t('Already registered?') }}</Link>
            </p>
        </form>
    </GuestLayout>
</template>
