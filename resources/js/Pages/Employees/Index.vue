<script setup>
import InputError from '@/Components/InputError.vue';
import Modal from '@/Components/Modal.vue';
import Badge from '@/Components/ui/Badge.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatDate, fromNow } from '@/lib/format';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { IconMailForward, IconScan, IconTrash, IconUserPlus } from '@tabler/icons-vue';
import { computed, ref } from 'vue';

const props = defineProps({
    employees: { type: Array, required: true },
    roles: { type: Array, required: true },
});

const roleHelp = {
    owner: 'Everything, including team and branding.',
    manager: 'Customers, programs, scanning and all transactions.',
    staff: 'Scanner only, plus their own scans.',
};

// ---- invite ------------------------------------------------------------------------------------------
const inviting = ref(false);
const invite = useForm({ email: '', role: 'staff', can_scan: true });
function sendInvite() {
    invite.post(route('employees.store'), {
        preserveScroll: true,
        onSuccess: () => {
            inviting.value = false;
            invite.reset();
        },
    });
}

// ---- inline edits ------------------------------------------------------------------------------------
const pageErrors = computed(() => usePage().props.errors ?? {});
const saving = ref(null);
function save(employee, patch) {
    saving.value = employee.id;
    router.put(route('employees.update', employee.id), { role: employee.role, can_scan: employee.can_scan, ...patch }, {
        preserveScroll: true,
        onFinish: () => (saving.value = null),
    });
}
const resend = (employee) => router.post(route('employees.resend', employee.id), {}, { preserveScroll: true });

const removing = ref(null);
const busy = ref(false);
function remove() {
    busy.value = true;
    router.delete(route('employees.destroy', removing.value.id), {
        preserveScroll: true,
        onFinish: () => {
            busy.value = false;
            removing.value = null;
        },
    });
}

const statusTone = { active: 'green', invited: 'blue', expired: 'amber' };
const statusLabel = { active: 'Active', invited: 'Invited', expired: 'Invitation expired' };
const input = 'mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
const initial = (e) => (e.name || e.email).trim().charAt(0).toUpperCase();
</script>

<template>
    <AdminLayout :title="$t('Employees')">
        <PageHeader :title="$t('Employees')" :description="$t('Invite your team. Each person signs in with their own account, so every stamp is traceable.')">
            <template #actions>
                <button type="button" class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700" @click="inviting = true">
                    <IconUserPlus class="h-4 w-4" />
                    {{ $t('Invite') }}
                </button>
            </template>
        </PageHeader>

        <InputError v-if="pageErrors.role || pageErrors.employee" class="mb-4 rounded-lg bg-rose-50 px-4 py-3" :message="pageErrors.role || pageErrors.employee" />

        <div class="overflow-hidden rounded-xl bg-white shadow-card ring-1 ring-slate-900/5">
            <ul class="divide-y divide-slate-100">
                <li v-for="employee in employees" :key="employee.id" class="flex flex-wrap items-center gap-x-6 gap-y-3 px-5 py-4" :class="{ 'opacity-60': saving === employee.id }">
                    <div class="flex min-w-0 flex-1 basis-64 items-center gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold" :class="employee.status === 'active' ? 'bg-brand-50 text-brand-700' : 'bg-slate-100 text-slate-400'">
                            {{ initial(employee) }}
                        </span>
                        <div class="min-w-0">
                            <p class="flex items-center gap-2 truncate font-medium text-slate-900">
                                {{ employee.name || employee.email }}
                                <span v-if="employee.is_self" class="text-xs font-normal text-slate-400">({{ $t('you') }})</span>
                            </p>
                            <p v-if="employee.name" class="truncate text-sm text-slate-500" dir="ltr">{{ employee.email }}</p>
                            <p v-else class="text-xs text-slate-500">{{ $t('Invited :date', { date: formatDate(employee.invited_at) }) }}</p>
                        </div>
                    </div>

                    <div class="w-40">
                        <select
                            :value="employee.role"
                            class="block w-full rounded-lg border-slate-300 py-1.5 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500"
                            :aria-label="$t('Role')"
                            :title="$t(roleHelp[employee.role])"
                            :disabled="saving === employee.id"
                            @change="save(employee, { role: $event.target.value })"
                        >
                            <option v-for="r in roles" :key="r.value" :value="r.value">{{ r.label }}</option>
                        </select>
                    </div>

                    <label class="flex items-center gap-2 text-sm text-slate-600" :title="$t('Can use the scanner')">
                        <input
                            type="checkbox"
                            :checked="employee.can_scan"
                            class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                            :disabled="saving === employee.id"
                            @change="save(employee, { can_scan: $event.target.checked })"
                        />
                        <IconScan class="h-4 w-4 text-slate-400" />
                        {{ $t('Scanner') }}
                    </label>

                    <div class="w-36 text-sm">
                        <Badge v-if="employee.status !== 'active'" :tone="statusTone[employee.status]">{{ $t(statusLabel[employee.status]) }}</Badge>
                        <template v-else>
                            <p class="tabular font-medium text-slate-800">{{ $tChoice(':count scan|:count scans', employee.scans_30d) }}</p>
                            <p class="text-xs text-slate-500">{{ $t('last 30 days') }}</p>
                        </template>
                    </div>

                    <div class="w-32 text-xs text-slate-500">
                        <template v-if="employee.status === 'active'">
                            <span class="block text-slate-400">{{ $t('Last active') }}</span>
                            {{ employee.last_active_at ? fromNow(employee.last_active_at) : $t('Never') }}
                        </template>
                        <button v-else type="button" class="inline-flex items-center gap-1 font-medium text-brand-600 hover:text-brand-700" @click="resend(employee)">
                            <IconMailForward class="h-4 w-4" />
                            {{ $t('Resend') }}
                        </button>
                    </div>

                    <button
                        v-if="!employee.is_self"
                        type="button"
                        class="ms-auto rounded-md p-2 text-slate-400 hover:bg-rose-50 hover:text-rose-600"
                        :aria-label="employee.status === 'active' ? $t('Remove from team') : $t('Cancel invitation')"
                        @click="removing = employee"
                    >
                        <IconTrash class="h-4 w-4" />
                    </button>
                    <span v-else class="ms-auto w-8" />
                </li>
            </ul>
        </div>

        <dl class="mt-6 grid gap-3 text-sm sm:grid-cols-3">
            <div v-for="r in roles" :key="r.value" class="rounded-lg bg-slate-50 px-4 py-3">
                <dt class="font-medium text-slate-800">{{ r.label }}</dt>
                <dd class="mt-0.5 text-slate-500">{{ $t(roleHelp[r.value]) }}</dd>
            </div>
        </dl>

        <Modal :show="inviting" max-width="md" @close="inviting = false">
            <form class="p-6" @submit.prevent="sendInvite">
                <h3 class="text-base font-semibold text-slate-900">{{ $t('Invite a team member') }}</h3>
                <p class="mt-1 text-sm text-slate-500">{{ $t('They get an email with a link to set their password. The link works for 7 days.') }}</p>

                <label for="invite-email" class="mt-5 block text-sm font-medium text-slate-700">{{ $t('Email') }}</label>
                <input id="invite-email" v-model="invite.email" type="email" dir="ltr" required autofocus :class="input" />
                <InputError class="mt-1" :message="invite.errors.email" />

                <fieldset class="mt-5">
                    <legend class="text-sm font-medium text-slate-700">{{ $t('Role') }}</legend>
                    <div class="mt-2 space-y-2">
                        <label
                            v-for="r in roles"
                            :key="r.value"
                            class="flex cursor-pointer items-start gap-3 rounded-lg p-3 ring-1 transition"
                            :class="invite.role === r.value ? 'bg-brand-50/60 ring-brand-500' : 'ring-slate-200 hover:bg-slate-50'"
                        >
                            <input v-model="invite.role" type="radio" :value="r.value" class="mt-0.5 h-4 w-4 border-slate-300 text-brand-600 focus:ring-brand-500" />
                            <span>
                                <span class="block text-sm font-medium text-slate-800">{{ r.label }}</span>
                                <span class="block text-xs text-slate-500">{{ $t(roleHelp[r.value]) }}</span>
                            </span>
                        </label>
                    </div>
                </fieldset>

                <label class="mt-4 flex items-center gap-2 text-sm text-slate-700">
                    <input v-model="invite.can_scan" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500" />
                    {{ $t('Can use the scanner') }}
                </label>

                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" class="rounded-lg px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100" @click="inviting = false">{{ $t('Cancel') }}</button>
                    <button type="submit" class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-60" :disabled="invite.processing">
                        {{ $t('Send invitation') }}
                    </button>
                </div>
            </form>
        </Modal>

        <ConfirmDialog
            :show="!!removing"
            :title="removing?.status === 'active' ? $t('Remove from team?') : $t('Cancel invitation?')"
            :message="removing?.status === 'active' ? $t('They are signed out of the scanner and can no longer open your business. Their past stamps stay in the history.') : $t('The invitation link stops working.')"
            :confirm-label="removing?.status === 'active' ? $t('Remove') : $t('Cancel invitation')"
            :processing="busy"
            @confirm="remove"
            @close="removing = null"
        />
    </AdminLayout>
</template>
