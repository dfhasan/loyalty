<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, useForm } from '@inertiajs/vue3';

const form = useForm({ password: '' });

const submit = () => {
    form.post(route('password.confirm'), { onFinish: () => form.reset() });
};
</script>

<template>
    <GuestLayout :title="$t('Confirm Password')" :subtitle="$t('This is a secure area of the application. Please confirm your password before continuing.')">
        <Head :title="$t('Confirm Password')" />

        <form class="space-y-5" @submit.prevent="submit">
            <div>
                <InputLabel for="password" :value="$t('Password')" />
                <TextInput id="password" v-model="form.password" type="password" class="mt-1 block w-full" required autocomplete="current-password" autofocus />
                <InputError class="mt-2" :message="form.errors.password" />
            </div>
            <PrimaryButton class="w-full justify-center" :disabled="form.processing">{{ $t('Confirm') }}</PrimaryButton>
        </form>
    </GuestLayout>
</template>
