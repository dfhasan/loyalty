<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import LocaleSwitcher from '@/Components/LocaleSwitcher.vue';
import { Head, Link } from '@inertiajs/vue3';
import { IconBuildingOff } from '@tabler/icons-vue';
</script>

<template>
    <Head :title="$t('Business suspended')" />
    <div class="flex min-h-screen flex-col items-center justify-center bg-slate-50 px-6 text-center">
        <div class="absolute end-4 top-4"><LocaleSwitcher /></div>
        <ApplicationLogo class="h-10 w-10 text-brand-600" />
        <span class="mt-10 flex h-14 w-14 items-center justify-center rounded-full bg-amber-50 text-amber-600">
            <IconBuildingOff class="h-7 w-7" />
        </span>
        <h1 class="mt-4 text-xl font-semibold text-slate-900">{{ $t('This business is suspended. Contact support.') }}</h1>
        <p class="mt-2 max-w-md text-sm text-slate-500">{{ $t('The admin panel and the scanner are unavailable until the platform team restores the account. Customers’ cards stay in their wallets.') }}</p>
        <div class="mt-6">
            <Link :href="route('logout')" method="post" as="button" class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">
                {{ $t('Log Out') }}
            </Link>
        </div>
    </div>
</template>
