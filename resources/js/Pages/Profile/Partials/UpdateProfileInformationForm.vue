<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';

defineProps({
    mustVerifyEmail: Boolean,
    status: String,
});

const user = usePage().props.auth.user;
const form = useForm({ name: user.name, email: user.email });
</script>

<template>
    <section>
        <header>
            <h2 class="text-lg font-semibold text-slate-900">{{ $t('Profile Information') }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ $t("Update your account's profile information and email address.") }}</p>
        </header>

        <form class="mt-6 space-y-6" @submit.prevent="form.patch(route('profile.update'))">
            <div>
                <InputLabel for="name" :value="$t('Name')" />
                <TextInput id="name" v-model="form.name" type="text" class="mt-1 block w-full" required autocomplete="name" />
                <InputError class="mt-2" :message="form.errors.name" />
            </div>

            <div>
                <InputLabel for="email" :value="$t('Email')" />
                <TextInput id="email" v-model="form.email" type="email" class="mt-1 block w-full" required autocomplete="username" />
                <InputError class="mt-2" :message="form.errors.email" />
            </div>

            <div v-if="mustVerifyEmail && user.email_verified_at === null">
                <p class="mt-2 text-sm text-slate-800">
                    {{ $t('Your email address is unverified.') }}
                    <Link :href="route('verification.send')" method="post" as="button" class="text-sm font-medium text-brand-600 underline hover:text-brand-700">
                        {{ $t('Click here to re-send the verification email.') }}
                    </Link>
                </p>
                <div v-show="status === 'verification-link-sent'" class="mt-2 text-sm font-medium text-emerald-600">
                    {{ $t('A new verification link has been sent to your email address.') }}
                </div>
            </div>

            <div class="flex items-center gap-4">
                <PrimaryButton :loading="form.processing">{{ $t('Save') }}</PrimaryButton>
                <Transition enter-active-class="transition" enter-from-class="opacity-0" leave-active-class="transition" leave-to-class="opacity-0">
                    <p v-if="form.recentlySuccessful" class="text-sm text-slate-500">{{ $t('Saved.') }}</p>
                </Transition>
            </div>
        </form>
    </section>
</template>
