<script setup>
import InputError from '@/Components/InputError.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { IconArrowLeft } from '@tabler/icons-vue';
import { computed } from 'vue';

const props = defineProps({
    customer: { type: Object, default: null },
    programs: { type: Array, default: () => [] },
});

const editing = computed(() => !!props.customer);
const c = props.customer ?? {};
const form = useForm({
    name: c.name ?? '',
    phone: c.phone ?? '',
    email: c.email ?? '',
    locale: c.locale ?? usePage().props.auth?.business?.default_locale ?? 'en',
    marketing_consent: c.marketing_consent ?? false,
    program_id: props.programs.length === 1 ? props.programs[0].id : '',
});

function submit() {
    form.transform((data) => ({ ...data, program_id: data.program_id || null }));
    if (editing.value) form.put(route('customers.update', props.customer.id));
    else form.post(route('customers.store'));
}

const input = 'mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
const title = computed(() => (editing.value ? props.customer.name : 'Add customer'));
</script>

<template>
    <AdminLayout :title="editing ? title : $t(title)">
        <PageHeader :title="editing ? title : $t(title)" :description="editing ? '' : $t('If the phone or email is already registered, you will be taken to that customer instead of creating a duplicate.')">
            <template #breadcrumb>
                <Link :href="editing ? route('customers.show', customer.id) : route('customers.index')" class="mb-1 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-700">
                    <IconArrowLeft class="h-4 w-4 rtl:rotate-180" />
                    {{ editing ? customer.name : $t('Customers') }}
                </Link>
            </template>
        </PageHeader>

        <form class="max-w-2xl rounded-xl bg-white p-6 shadow-card ring-1 ring-slate-900/5" novalidate @submit.prevent="submit">
            <div class="grid gap-5 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label for="name" class="block text-sm font-medium text-slate-700">{{ $t('Full name') }}</label>
                    <input id="name" v-model="form.name" type="text" maxlength="120" required autocomplete="off" :class="input" />
                    <InputError class="mt-1" :message="form.errors.name" />
                </div>
                <div>
                    <label for="phone" class="block text-sm font-medium text-slate-700">{{ $t('Phone') }}</label>
                    <input id="phone" v-model="form.phone" type="tel" dir="ltr" inputmode="tel" autocomplete="off" placeholder="+965 5555 1234" :class="input" />
                    <InputError class="mt-1" :message="form.errors.phone" />
                </div>
                <div>
                    <label for="email" class="block text-sm font-medium text-slate-700">{{ $t('Email') }}</label>
                    <input id="email" v-model="form.email" type="email" dir="ltr" autocomplete="off" :class="input" />
                    <InputError class="mt-1" :message="form.errors.email" />
                </div>
                <p class="-mt-3 text-xs text-slate-500 sm:col-span-2">{{ $t('A phone number or an email is required.') }}</p>
                <div>
                    <label for="locale" class="block text-sm font-medium text-slate-700">{{ $t('Card language') }}</label>
                    <select id="locale" v-model="form.locale" :class="input">
                        <option value="en">English</option>
                        <option value="ar">العربية</option>
                    </select>
                    <InputError class="mt-1" :message="form.errors.locale" />
                </div>
                <div v-if="!editing">
                    <label for="program_id" class="block text-sm font-medium text-slate-700">{{ $t('Give a card for') }}</label>
                    <select id="program_id" v-model="form.program_id" :class="input">
                        <option value="">{{ $t('No card yet') }}</option>
                        <option v-for="p in programs" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                    <InputError class="mt-1" :message="form.errors.program_id" />
                </div>
                <label class="flex items-start gap-3 sm:col-span-2">
                    <input v-model="form.marketing_consent" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500" />
                    <span class="text-sm text-slate-700">
                        {{ $t('Agreed to receive offers') }}
                        <span class="block text-xs text-slate-500">{{ $t('Only tick this if the customer said yes.') }}</span>
                    </span>
                </label>
            </div>
            <div class="mt-6 flex justify-end gap-3 border-t border-slate-100 pt-5">
                <Link :href="editing ? route('customers.show', customer.id) : route('customers.index')" class="rounded-lg px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100">{{ $t('Cancel') }}</Link>
                <button type="submit" class="rounded-lg bg-brand-600 px-5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 disabled:opacity-60" :disabled="form.processing">
                    {{ editing ? $t('Save changes') : $t('Add customer') }}
                </button>
            </div>
        </form>
    </AdminLayout>
</template>
