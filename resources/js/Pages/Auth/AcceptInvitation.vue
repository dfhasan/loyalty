<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { IconClockX } from '@tabler/icons-vue';

const props = defineProps({
    token: { type: String, required: true },
    business: { type: String, required: true },
    email: { type: String, required: true },
    role: { type: String, required: true },
    expired: Boolean,
    hasAccount: Boolean,
});

const form = useForm({ name: '', password: '', password_confirmation: '' });
const submit = () => form.post(route('invitations.store', props.token), { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <GuestLayout :title="$t('Join :business', { business })" :subtitle="expired ? '' : $t('You were invited as :role.', { role })">
        <Head :title="$t('Join :business', { business })" />

        <div v-if="expired" class="text-center">
            <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-amber-50 text-amber-600">
                <IconClockX class="h-6 w-6" />
            </span>
            <p class="mt-4 text-sm text-slate-600">{{ $t('This invitation has expired. Ask the owner to send a new one.') }}</p>
        </div>

        <form v-else class="space-y-5" @submit.prevent="submit">
            <div>
                <InputLabel for="email" :value="$t('Email')" />
                <TextInput id="email" :model-value="email" type="email" class="mt-1 block w-full bg-slate-50" dir="ltr" readonly />
                <InputError class="mt-2" :message="form.errors.email" />
            </div>

            <template v-if="hasAccount">
                <p class="rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-800">{{ $t('You already have an account with this email. Enter its password to join.') }}</p>
                <div>
                    <InputLabel for="password" :value="$t('Password')" />
                    <TextInput id="password" v-model="form.password" type="password" class="mt-1 block w-full" required autofocus autocomplete="current-password" />
                    <InputError class="mt-2" :message="form.errors.password" />
                </div>
            </template>

            <template v-else>
                <div>
                    <InputLabel for="name" :value="$t('Your name')" />
                    <TextInput id="name" v-model="form.name" type="text" class="mt-1 block w-full" required autofocus autocomplete="name" />
                    <InputError class="mt-2" :message="form.errors.name" />
                </div>
                <div>
                    <InputLabel for="password" :value="$t('Choose a password')" />
                    <TextInput id="password" v-model="form.password" type="password" class="mt-1 block w-full" required autocomplete="new-password" />
                    <InputError class="mt-2" :message="form.errors.password" />
                </div>
                <div>
                    <InputLabel for="password_confirmation" :value="$t('Confirm Password')" />
                    <TextInput id="password_confirmation" v-model="form.password_confirmation" type="password" class="mt-1 block w-full" required autocomplete="new-password" />
                </div>
            </template>

            <PrimaryButton class="w-full justify-center" :disabled="form.processing">{{ $t('Join :business', { business }) }}</PrimaryButton>
        </form>
    </GuestLayout>
</template>
