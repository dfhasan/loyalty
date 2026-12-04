<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { Head, Link } from '@inertiajs/vue3';
import { IconBuildingOff } from '@tabler/icons-vue';
</script>

<template>
    <Head :title="$t('No business')" />
    <div class="flex min-h-screen flex-col items-center justify-center bg-slate-50 px-6 text-center">
        <ApplicationLogo class="h-10 w-10 text-brand-600" />
        <span class="mt-10 flex h-14 w-14 items-center justify-center rounded-full bg-amber-50 text-amber-600">
            <IconBuildingOff class="h-7 w-7" />
        </span>
        <h1 class="mt-4 text-xl font-semibold text-slate-900">{{ $t('Your account is not linked to a business.') }}</h1>
        <p class="mt-2 max-w-md text-sm text-slate-500">{{ $t('Ask the business owner to invite you, or register your own business.') }}</p>
        <div class="mt-6 flex gap-3">
            <Link :href="route('logout')" method="post" as="button" class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">
                {{ $t('Log Out') }}
            </Link>
        </div>
    </div>
</template>
