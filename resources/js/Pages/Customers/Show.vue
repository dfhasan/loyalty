<script setup>
import InputError from '@/Components/InputError.vue';
import LoyaltyCardPreview from '@/Components/LoyaltyCardPreview.vue';
import Modal from '@/Components/Modal.vue';
import Badge from '@/Components/ui/Badge.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatDate, formatDateTime, fromNow } from '@/lib/format';
import { Link, router, useForm } from '@inertiajs/vue3';
import {
    IconAdjustmentsHorizontal, IconArrowLeft, IconCheck, IconCopy, IconGift, IconMail, IconMinus,
    IconPencil, IconPhone, IconPlayerPause, IconPlayerPlay, IconPlus, IconQrcode, IconRefresh, IconTrash,
} from '@tabler/icons-vue';
import { ref } from 'vue';

const props = defineProps({
    customer: { type: Object, required: true },
    cards: { type: Array, required: true },
    timeline: { type: Array, required: true },
    enrollable: { type: Array, default: () => [] },
});

// ---- copy card link -------------------------------------------------------------------------------
const copiedId = ref(null);
async function copyLink(card) {
    try {
        await navigator.clipboard.writeText(card.card_url);
        copiedId.value = card.id;
        setTimeout(() => (copiedId.value = null), 2000);
    } catch {
        window.prompt('', card.card_url);
    }
}

// ---- confirmations (rotate QR, suspend, delete) ---------------------------------------------------
const pending = ref(null); // { kind, card? }
const busy = ref(false);
function confirmPending() {
    const { kind, card } = pending.value;
    const done = { preserveScroll: true, onFinish: () => { busy.value = false; pending.value = null; } };
    busy.value = true;
    if (kind === 'rotate') router.post(route('cards.rotate-qr', card.id), {}, done);
    if (kind === 'suspend') router.patch(route('cards.status', card.id), { status: 'suspended' }, done);
    if (kind === 'delete') router.delete(route('customers.destroy', props.customer.id), { onFinish: done.onFinish });
}
const reactivate = (card) => router.patch(route('cards.status', card.id), { status: 'active' }, { preserveScroll: true });

// ---- manual adjustment ------------------------------------------------------------------------------
const adjusting = ref(null);
const adjust = useForm({ quantity: 1, note: '' });
function openAdjust(card) {
    adjust.reset();
    adjust.clearErrors();
    adjusting.value = card;
}
const step = (delta) => {
    const next = adjust.quantity + delta;
    if (next === 0) adjust.quantity = delta > 0 ? 1 : -1;
    else adjust.quantity = Math.max(-50, Math.min(50, next));
};
function submitAdjust() {
    adjust.post(route('cards.adjust', adjusting.value.id), {
        preserveScroll: true,
        onSuccess: () => (adjusting.value = null),
    });
}

// ---- enroll in another program ---------------------------------------------------------------------
const enroll = useForm({ program_id: props.enrollable[0]?.id ?? '' });
const submitEnroll = () => enroll.post(route('customers.cards.store', props.customer.id), { preserveScroll: true });

// ---- labels -----------------------------------------------------------------------------------------
const statusTone = { active: 'green', suspended: 'red', expired: 'amber' };
const statusLabel = { active: 'Active', suspended: 'Suspended', expired: 'Expired' };
const rewardTone = { available: 'brand', redeemed: 'slate', expired: 'amber' };
const rewardLabel = { available: 'Ready', redeemed: 'Redeemed', expired: 'Expired' };
const typeMeta = {
    stamp: { label: 'Stamp', dot: 'bg-emerald-500' },
    reward_issued: { label: 'Reward earned', dot: 'bg-brand-500' },
    reward_redeemed: { label: 'Reward redeemed', dot: 'bg-sky-500' },
    adjustment: { label: 'Adjustment', dot: 'bg-amber-500' },
    void: { label: 'Voided', dot: 'bg-rose-500' },
};
const signed = (n) => (n > 0 ? `+${n}` : `${n}`);
const section = 'rounded-xl bg-white shadow-card ring-1 ring-slate-900/5';
</script>

<template>
    <AdminLayout :title="customer.name">
        <PageHeader :title="customer.name" :description="$t('Customer since :date', { date: formatDate(customer.created_at) })">
            <template #breadcrumb>
                <Link :href="route('customers.index')" class="mb-1 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-700">
                    <IconArrowLeft class="h-4 w-4 rtl:rotate-180" />
                    {{ $t('Customers') }}
                </Link>
            </template>
            <template #actions>
                <Link :href="route('customers.edit', customer.id)" class="inline-flex items-center gap-2 rounded-lg bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm ring-1 ring-slate-200 hover:bg-slate-50">
                    <IconPencil class="h-4 w-4" />
                    {{ $t('Edit') }}
                </Link>
                <button type="button" class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium text-rose-700 hover:bg-rose-50" @click="pending = { kind: 'delete' }">
                    <IconTrash class="h-4 w-4" />
                    {{ $t('Delete') }}
                </button>
            </template>
        </PageHeader>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
            <div class="space-y-6">
                <!-- Cards -->
                <section v-for="card in cards" :key="card.id" :class="section">
                    <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-4">
                        <h2 class="text-base font-semibold text-slate-900">{{ card.program.name }}</h2>
                        <Badge :tone="statusTone[card.status]">{{ $t(statusLabel[card.status]) }}</Badge>
                        <Badge v-if="card.program.archived" tone="amber">{{ $t('Program archived') }}</Badge>
                        <span class="tabular ms-auto text-xs font-medium tracking-wider text-slate-500" dir="ltr">{{ card.display_code }}</span>
                    </div>

                    <div class="grid gap-6 p-5 lg:grid-cols-[320px_minmax(0,1fr)]">
                        <LoyaltyCardPreview
                            :design="card.design"
                            :strip-url="card.strip_url"
                            :stamps-count="card.stamps_count"
                            :stamps-required="card.stamps_required"
                            :rewards-available="card.rewards_available"
                            :reward-title="card.program.reward_title"
                            :program-name="card.program.name"
                            :display-code="card.display_code"
                            :qr-svg="card.qr_svg"
                            :class="{ 'opacity-60 grayscale': card.status !== 'active' }"
                        />

                        <div class="min-w-0 space-y-5">
                            <dl class="grid grid-cols-3 gap-3 text-center">
                                <div class="rounded-lg bg-slate-50 px-2 py-3">
                                    <dt class="text-xs text-slate-500">{{ $t('Stamps') }}</dt>
                                    <dd class="tabular mt-1 text-lg font-semibold text-slate-900" dir="ltr">{{ card.stamps_count }}/{{ card.stamps_required }}</dd>
                                </div>
                                <div class="rounded-lg bg-slate-50 px-2 py-3">
                                    <dt class="text-xs text-slate-500">{{ $t('Rewards ready') }}</dt>
                                    <dd class="tabular mt-1 text-lg font-semibold" :class="card.rewards_available ? 'text-brand-700' : 'text-slate-900'">{{ card.rewards_available }}</dd>
                                </div>
                                <div class="rounded-lg bg-slate-50 px-2 py-3">
                                    <dt class="text-xs text-slate-500">{{ $t('All-time stamps') }}</dt>
                                    <dd class="tabular mt-1 text-lg font-semibold text-slate-900">{{ card.lifetime_stamps }}</dd>
                                </div>
                            </dl>
                            <p class="text-xs text-slate-500">
                                {{ $t('Last stamp') }}: <span class="font-medium text-slate-700">{{ card.last_stamped_at ? fromNow(card.last_stamped_at) : $t('Never') }}</span>
                            </p>

                            <div class="flex flex-wrap gap-2">
                                <button type="button" class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800" @click="openAdjust(card)">
                                    <IconAdjustmentsHorizontal class="h-4 w-4" />
                                    {{ $t('Adjust stamps') }}
                                </button>
                                <button type="button" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3 py-2 text-sm font-medium text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50" @click="copyLink(card)">
                                    <component :is="copiedId === card.id ? IconCheck : IconCopy" class="h-4 w-4" :class="{ 'text-emerald-600': copiedId === card.id }" />
                                    {{ copiedId === card.id ? $t('Copied') : $t('Copy card link') }}
                                </button>
                                <button type="button" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3 py-2 text-sm font-medium text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50" @click="pending = { kind: 'rotate', card }">
                                    <IconRefresh class="h-4 w-4" />
                                    {{ $t('New QR code') }}
                                </button>
                                <button
                                    v-if="card.status === 'active'"
                                    type="button"
                                    class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-medium text-rose-700 hover:bg-rose-50"
                                    @click="pending = { kind: 'suspend', card }"
                                >
                                    <IconPlayerPause class="h-4 w-4" />
                                    {{ $t('Suspend') }}
                                </button>
                                <button
                                    v-else-if="card.status === 'suspended'"
                                    type="button"
                                    class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-medium text-emerald-700 hover:bg-emerald-50"
                                    @click="reactivate(card)"
                                >
                                    <IconPlayerPlay class="h-4 w-4" />
                                    {{ $t('Reactivate') }}
                                </button>
                            </div>

                            <div v-if="card.rewards.length">
                                <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ $t('Rewards') }}</h3>
                                <ul class="mt-2 divide-y divide-slate-100 rounded-lg ring-1 ring-slate-100">
                                    <li v-for="reward in card.rewards" :key="reward.id" class="flex items-center gap-3 px-3 py-2 text-sm">
                                        <IconGift class="h-4 w-4 shrink-0" :class="reward.status === 'available' ? 'text-brand-600' : 'text-slate-400'" />
                                        <span class="min-w-0 flex-1 truncate text-slate-700">{{ reward.title }}</span>
                                        <span class="hidden text-xs text-slate-400 sm:inline">{{ formatDate(reward.created_at) }}</span>
                                        <Badge :tone="rewardTone[reward.status]">{{ $t(rewardLabel[reward.status]) }}</Badge>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </section>

                <div v-if="!cards.length" :class="[section, 'flex flex-col items-center px-6 py-12 text-center']">
                    <IconQrcode class="h-8 w-8 text-slate-300" />
                    <p class="mt-3 text-sm font-medium text-slate-700">{{ $t('No loyalty card yet') }}</p>
                </div>

                <form v-if="enrollable.length" :class="[section, 'flex flex-wrap items-center gap-3 px-5 py-4']" @submit.prevent="submitEnroll">
                    <span class="text-sm font-medium text-slate-700">{{ $t('Give a card for') }}</span>
                    <select v-model="enroll.program_id" class="rounded-lg border-slate-300 py-2 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500" :aria-label="$t('Program')">
                        <option v-for="p in enrollable" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-brand-600 px-3 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-60" :disabled="enroll.processing">
                        <IconPlus class="h-4 w-4" />
                        {{ $t('Issue card') }}
                    </button>
                    <InputError :message="enroll.errors.program_id" />
                </form>
            </div>

            <!-- Profile + history -->
            <aside class="space-y-6">
                <section :class="[section, 'p-5']">
                    <h2 class="text-sm font-semibold text-slate-900">{{ $t('Contact') }}</h2>
                    <ul class="mt-3 space-y-2.5 text-sm">
                        <li v-if="customer.phone" class="flex items-center gap-2.5 text-slate-700">
                            <IconPhone class="h-4 w-4 text-slate-400" />
                            <a :href="`tel:${customer.phone}`" class="tabular hover:text-brand-700" dir="ltr">{{ customer.phone }}</a>
                        </li>
                        <li v-if="customer.email" class="flex items-center gap-2.5 text-slate-700">
                            <IconMail class="h-4 w-4 text-slate-400" />
                            <a :href="`mailto:${customer.email}`" class="truncate hover:text-brand-700" dir="ltr">{{ customer.email }}</a>
                        </li>
                    </ul>
                    <dl class="mt-4 space-y-2 border-t border-slate-100 pt-4 text-sm">
                        <div class="flex justify-between gap-3">
                            <dt class="text-slate-500">{{ $t('Card language') }}</dt>
                            <dd class="text-slate-700">{{ customer.locale === 'ar' ? 'العربية' : 'English' }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-slate-500">{{ $t('Offers') }}</dt>
                            <dd class="text-slate-700">{{ customer.marketing_consent ? $t('Agreed') : $t('Not agreed') }}</dd>
                        </div>
                    </dl>
                </section>

                <section :class="[section, 'p-5']">
                    <h2 class="text-sm font-semibold text-slate-900">{{ $t('History') }}</h2>
                    <ol v-if="timeline.length" class="relative mt-4 space-y-4 border-s border-slate-200 ps-5">
                        <li v-for="event in timeline" :key="event.id" class="relative">
                            <span class="absolute -start-[25px] top-1.5 h-2.5 w-2.5 rounded-full ring-4 ring-white" :class="typeMeta[event.type]?.dot ?? 'bg-slate-400'" />
                            <p class="text-sm text-slate-800">
                                <span class="font-medium">{{ $t(typeMeta[event.type]?.label ?? event.type) }}</span>
                                <span v-if="event.type === 'adjustment'" class="tabular ms-1 font-semibold" :class="event.quantity > 0 ? 'text-emerald-700' : 'text-rose-700'" dir="ltr">{{ signed(event.quantity) }}</span>
                                <span v-if="event.item" class="text-slate-500"> · {{ event.item }}</span>
                            </p>
                            <p v-if="event.note" class="mt-0.5 text-xs italic text-slate-600">“{{ event.note }}”</p>
                            <p class="mt-0.5 text-xs text-slate-400" :title="formatDateTime(event.created_at)">
                                {{ fromNow(event.created_at) }}<template v-if="event.employee"> · <bdi>{{ event.employee }}</bdi></template><template v-if="cards.length > 1"> · <bdi>{{ event.program }}</bdi></template>
                            </p>
                        </li>
                    </ol>
                    <p v-else class="mt-3 text-sm text-slate-500">{{ $t('No visits yet.') }}</p>
                </section>
            </aside>
        </div>

        <!-- Adjust stamps -->
        <Modal :show="!!adjusting" max-width="md" @close="adjusting = null">
            <form v-if="adjusting" class="p-6" @submit.prevent="submitAdjust">
                <h3 class="text-base font-semibold text-slate-900">{{ $t('Adjust stamps') }}</h3>
                <p class="mt-1 text-sm text-slate-500">{{ $t('For corrections only. Cooldowns and daily limits do not apply. Every change is logged with your name.') }}</p>

                <div class="mt-5 flex items-center justify-center gap-4">
                    <button type="button" class="flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-700 hover:bg-slate-200" :aria-label="$t('Remove a stamp')" @click="step(-1)">
                        <IconMinus class="h-5 w-5" />
                    </button>
                    <span class="tabular w-20 text-center text-3xl font-semibold" :class="adjust.quantity > 0 ? 'text-emerald-700' : 'text-rose-700'" dir="ltr">{{ signed(adjust.quantity) }}</span>
                    <button type="button" class="flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-700 hover:bg-slate-200" :aria-label="$t('Add a stamp')" @click="step(1)">
                        <IconPlus class="h-5 w-5" />
                    </button>
                </div>
                <p class="mt-3 text-center text-sm text-slate-600" dir="ltr">
                    <span class="tabular">{{ adjusting.stamps_count }}/{{ adjusting.stamps_required }}</span>
                    →
                    <span class="tabular font-semibold">{{ Math.max(0, adjusting.stamps_count + adjust.quantity) }}</span>
                </p>
                <p v-if="adjusting.stamps_count + adjust.quantity >= adjusting.stamps_required" class="mt-1 text-center text-xs font-medium text-brand-700">
                    {{ $t('This completes the card and issues a reward.') }}
                </p>
                <InputError class="mt-2 text-center" :message="adjust.errors.quantity" />

                <label for="adjust-note" class="mt-5 block text-sm font-medium text-slate-700">{{ $t('Reason') }}</label>
                <textarea
                    id="adjust-note"
                    v-model="adjust.note"
                    rows="2"
                    maxlength="500"
                    required
                    :placeholder="$t('e.g. Stamp missed on Tuesday visit')"
                    class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500"
                />
                <InputError class="mt-1" :message="adjust.errors.note" />

                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" class="rounded-lg px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100" @click="adjusting = null">{{ $t('Cancel') }}</button>
                    <button type="submit" class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-60" :disabled="adjust.processing || adjust.note.trim().length < 3">
                        {{ $t('Save adjustment') }}
                    </button>
                </div>
            </form>
        </Modal>

        <ConfirmDialog
            :show="pending?.kind === 'rotate'"
            :title="$t('Issue a new QR code?')"
            :message="$t('Use this if the code was shared or photographed. The old code stops working now, and the card in their wallet updates by itself.')"
            :confirm-label="$t('Issue new code')"
            :danger="false"
            :processing="busy"
            @confirm="confirmPending"
            @close="pending = null"
        />
        <ConfirmDialog
            :show="pending?.kind === 'suspend'"
            :title="$t('Suspend this card?')"
            :message="$t('Staff cannot stamp or redeem on it until you reactivate it. Stamps and rewards are kept.')"
            :confirm-label="$t('Suspend')"
            :processing="busy"
            @confirm="confirmPending"
            @close="pending = null"
        />
        <ConfirmDialog
            :show="pending?.kind === 'delete'"
            :title="$t('Delete this customer?')"
            :message="$t('Their cards stop working and disappear from your lists. The visit history stays in your reports.')"
            :confirm-label="$t('Delete')"
            :processing="busy"
            @confirm="confirmPending"
            @close="pending = null"
        />
    </AdminLayout>
</template>
