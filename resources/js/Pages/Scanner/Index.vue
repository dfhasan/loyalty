<script setup>
import { useQrScanner } from '@/Composables/useQrScanner';
import ScannerLayout from '@/Layouts/ScannerLayout.vue';
import { trans } from 'laravel-vue-i18n';
import {
    IconAlertTriangle, IconBolt, IconBoltOff, IconCamera, IconCameraOff, IconCheck, IconGift,
    IconKeyboard, IconLoader2, IconRefresh, IconSearch, IconX,
} from '@tabler/icons-vue';
import axios from 'axios';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    business: { type: Object, required: true },
    canSearchCustomers: Boolean,
    customersUrl: { type: String, required: true },
});

// ---- camera ---------------------------------------------------------------------------------------
const video = ref(null);
const camera = useQrScanner(video);
camera.onDecode((value) => {
    if (!result.value && !busy.value) lookup(value);
});

// ---- settings -------------------------------------------------------------------------------------
const autoStamp = ref(localStorage.getItem('scanner.autoStamp') === '1');
watch(autoStamp, (on) => localStorage.setItem('scanner.autoStamp', on ? '1' : '0'));

// ---- state ----------------------------------------------------------------------------------------
const token = ref(null); // raw QR token of the card on screen: memory only, never shown or stored
const result = ref(null); // lookup / action response
const selectedItem = ref(null);
const busy = ref(false);
const banner = ref(null); // { tone: 'success'|'error', message, retry? }
const confirmRedeem = ref(null); // reward being confirmed
const manualOpen = ref(false);
const manualValue = ref('');
const codeHint = ref(null); // display code typed by hand

const items = computed(() => result.value?.items ?? []);
const rewards = computed(() => result.value?.available_rewards ?? []);
const card = computed(() => result.value?.card ?? null);
const eligibility = computed(() => result.value?.eligibility ?? { can_stamp: true });
const canStamp = computed(() => eligibility.value.can_stamp && (!items.value.length || selectedItem.value));
const filled = computed(() => Math.min(card.value?.stamps_count ?? 0, card.value?.stamps_required ?? 0));

// ---- feedback -------------------------------------------------------------------------------------
let audio;
function beep(ok) {
    try {
        audio ??= new (window.AudioContext || window.webkitAudioContext)();
        const osc = audio.createOscillator();
        const gain = audio.createGain();
        osc.frequency.value = ok ? 880 : 220;
        gain.gain.setValueAtTime(0.15, audio.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, audio.currentTime + (ok ? 0.15 : 0.35));
        osc.connect(gain).connect(audio.destination);
        osc.start();
        osc.stop(audio.currentTime + (ok ? 0.15 : 0.35));
    } catch {
        // No audio: the banner and vibration still tell the story.
    }
}

let bannerTimer;
function notify(tone, message, retry = null) {
    clearTimeout(bannerTimer);
    banner.value = { tone, message, retry };
    navigator.vibrate?.(tone === 'success' ? 60 : [80, 60, 80]);
    beep(tone === 'success');
    if (!retry) bannerTimer = setTimeout(() => (banner.value = null), tone === 'success' ? 3500 : 6000);
}

const errorMessage = (e) => e.response?.data?.error?.message
    ?? (e.response ? trans('Something went wrong. Please try again.') : trans('No connection. Check the network and try again.'));

// ---- requests -------------------------------------------------------------------------------------
const uuid = () => (crypto.randomUUID?.() ?? '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) =>
    (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16)));

async function lookup(value) {
    busy.value = true;
    banner.value = null;
    camera.pause();
    try {
        const { data } = await axios.post(route('scanner.lookup'), { qr_token: value });
        token.value = value;
        result.value = data;
        selectedItem.value = data.items?.length === 1 ? data.items[0].id : null;
        navigator.vibrate?.(30);
        if (autoStamp.value && data.eligibility?.can_stamp && !data.items?.length) {
            busy.value = false;
            return stamp();
        }
    } catch (e) {
        notify('error', errorMessage(e));
        camera.reset();
        camera.resume();
    } finally {
        busy.value = false;
    }
}

/**
 * One user action = one idempotency key. Network failures retry with the same key (twice
 * automatically, then via the banner's Retry), so a flaky connection can never double-stamp.
 */
async function send(kind, payload, attempt = 0) {
    busy.value = true;
    try {
        const { data } = await axios.post(route(`scanner.${kind}`), payload);
        // Keep lookup-only fields (items); the action response carries the fresh card state.
        result.value = { ...result.value, ...data, eligibility: kind === 'stamp' ? { can_stamp: false, reason: 'done' } : result.value.eligibility };
        notify('success', data.replayed ? trans('Already recorded') : data.message);
    } catch (e) {
        if (!e.response && attempt < 2) {
            await new Promise((r) => setTimeout(r, 1000 * (attempt + 1)));
            return send(kind, payload, attempt + 1);
        }
        notify('error', errorMessage(e), e.response ? null : () => send(kind, payload));
        if (e.response?.data?.error?.code === 'invalid_card') close();
    } finally {
        busy.value = false;
    }
}

function stamp() {
    if (!token.value || busy.value) return;
    send('stamp', { qr_token: token.value, idempotency_key: uuid(), program_item_id: selectedItem.value });
}

function redeem(reward) {
    confirmRedeem.value = null;
    send('redeem', { qr_token: token.value, idempotency_key: uuid(), reward_id: reward.id });
}

function close() {
    result.value = null;
    token.value = null;
    selectedItem.value = null;
    confirmRedeem.value = null;
    camera.reset();
    camera.resume();
}

// ---- manual entry ---------------------------------------------------------------------------------
function displayCode(input) {
    const clean = input.toUpperCase().replace(/[^A-Z0-9]/g, '');
    const code = clean.length === 8 && clean.startsWith('LC') ? clean.slice(2) : clean;
    return code.length === 6 ? `LC-${code}` : null;
}

function submitManual() {
    const value = manualValue.value.trim();
    codeHint.value = null;
    if (!value) return;
    const code = displayCode(value);
    if (code) {
        codeHint.value = code;
        return;
    }
    manualValue.value = '';
    lookup(value);
}

const reasonText = {
    cooldown_active: 'Stamped recently. Try again later.',
    program_inactive: 'This program is not running.',
    card_inactive: 'This card is not active.',
    done: 'Stamp added',
};

const minutes = (s) => Math.max(1, Math.ceil((s ?? 0) / 60));

onMounted(() => {
    // Ask for the camera straight away only if permission was already granted; otherwise wait for a tap.
    navigator.permissions?.query({ name: 'camera' }).then((p) => p.state === 'granted' && camera.start()).catch(() => {});
});
onBeforeUnmount(() => clearTimeout(bannerTimer));
</script>

<template>
    <ScannerLayout :title="$t('Scanner')">
        <template #header>
            <div class="flex items-center gap-2">
                <button
                    v-if="camera.torch.supported"
                    type="button"
                    class="flex h-12 w-12 items-center justify-center rounded-xl bg-white/10 text-white"
                    :aria-pressed="camera.torch.on"
                    :aria-label="$t('Flashlight')"
                    @click="camera.torch.toggle()"
                >
                    <component :is="camera.torch.on ? IconBolt : IconBoltOff" class="h-6 w-6" />
                </button>
                <button
                    type="button"
                    class="flex h-12 w-12 items-center justify-center rounded-xl bg-white/10 text-white"
                    :aria-label="$t('Enter code by hand')"
                    @click="manualOpen = !manualOpen"
                >
                    <IconKeyboard class="h-6 w-6" />
                </button>
            </div>
        </template>

        <div class="flex flex-1 flex-col px-4 pb-[max(env(safe-area-inset-bottom),1rem)] text-lg">
            <p class="truncate text-base text-white/60">{{ business.name }}</p>

            <!-- Result banner -->
            <Transition enter-active-class="transition duration-200" enter-from-class="-translate-y-2 opacity-0" leave-active-class="transition duration-150" leave-to-class="opacity-0">
                <div
                    v-if="banner"
                    role="alert"
                    class="fixed inset-x-0 top-0 z-50 flex items-center gap-3 px-5 pb-4 pt-[max(env(safe-area-inset-top),1rem)] text-lg font-semibold shadow-lg"
                    :class="banner.tone === 'success' ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white'"
                >
                    <component :is="banner.tone === 'success' ? IconCheck : IconAlertTriangle" class="h-7 w-7 shrink-0" />
                    <span class="flex-1">{{ banner.message }}</span>
                    <button v-if="banner.retry" type="button" class="flex h-12 items-center gap-2 rounded-xl bg-white/20 px-4" @click="banner.retry(); banner = null">
                        <IconRefresh class="h-5 w-5" />{{ $t('Retry') }}
                    </button>
                    <button v-else type="button" class="flex h-12 w-12 items-center justify-center rounded-xl bg-white/10" :aria-label="$t('Close')" @click="banner = null">
                        <IconX class="h-5 w-5" />
                    </button>
                </div>
            </Transition>

            <!-- Camera -->
            <div class="relative mt-3 aspect-square w-full overflow-hidden rounded-3xl bg-black ring-1 ring-white/10">
                <video ref="video" class="h-full w-full object-cover" muted playsinline />

                <!-- viewfinder -->
                <div v-if="camera.state.value === 'active'" class="pointer-events-none absolute inset-[14%] rounded-3xl border-4 border-white/80 shadow-[0_0_0_100vmax_rgba(0,0,0,.35)]" />
                <div v-if="busy" class="absolute inset-0 flex items-center justify-center bg-black/40">
                    <IconLoader2 class="h-12 w-12 animate-spin text-white" />
                </div>

                <!-- camera states -->
                <div v-if="camera.state.value !== 'active'" class="absolute inset-0 flex flex-col items-center justify-center gap-4 p-6 text-center">
                    <template v-if="camera.state.value === 'idle' || camera.state.value === 'starting'">
                        <IconCamera class="h-14 w-14 text-white/50" />
                        <p class="text-white/80">{{ $t('Point the camera at the customer’s card QR code.') }}</p>
                        <button type="button" class="flex h-14 items-center gap-2 rounded-2xl bg-white px-6 font-semibold text-slate-900 disabled:opacity-60" :disabled="camera.state.value === 'starting'" @click="camera.start()">
                            <IconLoader2 v-if="camera.state.value === 'starting'" class="h-5 w-5 animate-spin" />
                            {{ $t('Start camera') }}
                        </button>
                    </template>
                    <template v-else-if="camera.state.value === 'denied'">
                        <IconCameraOff class="h-14 w-14 text-rose-300" />
                        <p class="font-semibold">{{ $t('Camera access is blocked') }}</p>
                        <p class="text-base text-white/70">{{ $t('Allow the camera for this site in your browser settings (the lock or "aA" icon next to the address), then reload. You can also type the code below.') }}</p>
                        <button type="button" class="flex h-12 items-center gap-2 rounded-xl bg-white/10 px-5" @click="camera.start()">
                            <IconRefresh class="h-5 w-5" />{{ $t('Try again') }}
                        </button>
                    </template>
                    <template v-else>
                        <IconCameraOff class="h-14 w-14 text-white/50" />
                        <p class="font-semibold">{{ camera.error.value === 'insecure' ? $t('The camera needs a secure (https) connection') : $t('No camera found') }}</p>
                        <p class="text-base text-white/70">{{ $t('Type the code from the customer’s card instead.') }}</p>
                    </template>
                </div>
            </div>

            <!-- Manual entry -->
            <form v-if="manualOpen || ['denied', 'unavailable', 'error'].includes(camera.state.value)" class="mt-4" @submit.prevent="submitManual">
                <label for="manual" class="text-base text-white/70">{{ $t('Card token or display code') }}</label>
                <div class="mt-1.5 flex gap-2">
                    <input
                        id="manual"
                        v-model="manualValue"
                        dir="ltr"
                        autocomplete="off"
                        autocapitalize="off"
                        spellcheck="false"
                        maxlength="200"
                        class="h-14 min-w-0 flex-1 rounded-2xl border-0 bg-white/10 px-4 text-lg text-white placeholder:text-white/30 focus:ring-2 focus:ring-white/60"
                        placeholder="LC-7Q4K2M"
                    />
                    <button type="submit" class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-white text-slate-900" :aria-label="$t('Look up')">
                        <IconSearch class="h-6 w-6" />
                    </button>
                </div>
                <div v-if="codeHint" class="mt-3 rounded-2xl bg-white/10 p-4 text-base">
                    <p>{{ $t('A display code identifies a card but cannot add stamps. Scan the QR code to stamp.') }}</p>
                    <a v-if="canSearchCustomers" :href="`${customersUrl}?search=${encodeURIComponent(codeHint)}`" class="mt-3 flex h-12 items-center justify-center gap-2 rounded-xl bg-white font-semibold text-slate-900">
                        <IconSearch class="h-5 w-5" />{{ $t('Find :code in customers', { code: codeHint }) }}
                    </a>
                    <p v-else class="mt-2 text-white/70">{{ $t('Ask a manager to look up this code.') }}</p>
                </div>
            </form>

            <div class="mt-auto flex items-center justify-between gap-3 pt-6 text-base text-white/70">
                <label for="auto" class="flex-1">{{ $t('Add a stamp as soon as a card is scanned') }}</label>
                <button
                    id="auto"
                    type="button"
                    role="switch"
                    :aria-checked="autoStamp"
                    class="relative h-8 w-14 shrink-0 rounded-full transition"
                    :class="autoStamp ? 'bg-emerald-500' : 'bg-white/20'"
                    @click="autoStamp = !autoStamp"
                >
                    <span class="absolute top-1 h-6 w-6 rounded-full bg-white shadow transition-all" :class="autoStamp ? 'start-7' : 'start-1'" />
                </button>
            </div>
        </div>

        <!-- Result sheet -->
        <Transition enter-active-class="transition duration-200 ease-out" enter-from-class="translate-y-full" leave-active-class="transition duration-150 ease-in" leave-to-class="translate-y-full">
            <section
                v-if="result"
                class="fixed inset-x-0 bottom-0 z-40 max-h-[85dvh] overflow-y-auto rounded-t-3xl bg-white px-5 pb-[max(env(safe-area-inset-bottom),1.25rem)] pt-5 text-lg text-slate-900 shadow-2xl"
                :aria-label="$t('Card')"
            >
                <div class="flex items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-2xl font-bold tracking-tight">{{ result.customer.display_name }}</p>
                        <p class="truncate text-base text-slate-500">{{ card.program.name }} · <span dir="ltr" class="tabular">{{ card.display_code }}</span></p>
                    </div>
                    <button type="button" class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-600" :aria-label="$t('Close')" @click="close">
                        <IconX class="h-6 w-6" />
                    </button>
                </div>

                <!-- stamps -->
                <div class="mt-4 flex items-center gap-3">
                    <div class="flex flex-1 flex-wrap gap-1.5" dir="ltr" aria-hidden="true">
                        <span v-for="n in card.stamps_required" :key="n" class="h-4 w-4 rounded-full" :class="n <= filled ? 'bg-emerald-500' : 'bg-slate-200'" />
                    </div>
                    <span class="tabular shrink-0 text-xl font-semibold" dir="ltr">{{ card.stamps_count }} / {{ card.stamps_required }}</span>
                </div>

                <p v-if="card.rewards_available > 0" class="mt-3 inline-flex items-center gap-2 rounded-full bg-amber-100 px-3 py-1.5 text-base font-semibold text-amber-800">
                    <IconGift class="h-5 w-5" />
                    {{ $tChoice(':count reward ready|:count rewards ready', card.rewards_available) }}
                </p>

                <p v-if="!eligibility.can_stamp && eligibility.reason" class="mt-3 rounded-xl px-4 py-3 text-base" :class="eligibility.reason === 'done' ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800'">
                    {{ $t(reasonText[eligibility.reason] ?? 'This card cannot get a stamp right now.') }}
                    <span v-if="eligibility.reason === 'cooldown_active'" class="tabular">({{ $tChoice('in :count minute|in :count minutes', minutes(eligibility.retry_after_seconds)) }})</span>
                </p>

                <!-- items -->
                <fieldset v-if="items.length && eligibility.can_stamp" class="mt-4">
                    <legend class="text-base font-medium text-slate-600">{{ $t('What was bought?') }}</legend>
                    <div class="mt-2 grid grid-cols-2 gap-2">
                        <button
                            v-for="item in items"
                            :key="item.id"
                            type="button"
                            class="min-h-[48px] rounded-xl px-3 py-2 text-base font-medium ring-1 transition"
                            :class="selectedItem === item.id ? 'bg-slate-900 text-white ring-slate-900' : 'bg-white text-slate-800 ring-slate-200'"
                            :aria-pressed="selectedItem === item.id"
                            @click="selectedItem = item.id"
                        >
                            {{ item.name }}
                        </button>
                    </div>
                </fieldset>

                <div class="mt-5 space-y-3">
                    <button
                        v-if="eligibility.can_stamp"
                        type="button"
                        class="flex h-16 w-full items-center justify-center gap-2 rounded-2xl bg-emerald-600 text-xl font-bold text-white shadow-sm transition active:scale-[.99] disabled:bg-slate-300"
                        :disabled="!canStamp || busy"
                        @click="stamp"
                    >
                        <IconLoader2 v-if="busy" class="h-6 w-6 animate-spin" />
                        <IconCheck v-else class="h-6 w-6" />
                        {{ $t('Add stamp') }}
                    </button>

                    <template v-for="reward in rewards.slice(0, 1)" :key="reward.id">
                        <div v-if="confirmRedeem?.id === reward.id" class="rounded-2xl bg-amber-50 p-4 ring-1 ring-amber-200">
                            <p class="text-base font-semibold text-amber-900">{{ $t('Give the customer: :reward?', { reward: reward.title }) }}</p>
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                <button type="button" class="h-14 rounded-xl bg-white font-semibold text-slate-700 ring-1 ring-slate-200" @click="confirmRedeem = null">{{ $t('Cancel') }}</button>
                                <button type="button" class="h-14 rounded-xl bg-amber-500 font-bold text-white disabled:opacity-60" :disabled="busy" @click="redeem(reward)">{{ $t('Redeem') }}</button>
                            </div>
                        </div>
                        <button
                            v-else
                            type="button"
                            class="flex h-16 w-full items-center justify-center gap-2 rounded-2xl bg-amber-500 text-xl font-bold text-white shadow-sm disabled:opacity-60"
                            :disabled="busy"
                            @click="confirmRedeem = reward"
                        >
                            <IconGift class="h-6 w-6" />{{ $t('Redeem reward') }}
                        </button>
                    </template>

                    <button type="button" class="flex h-14 w-full items-center justify-center gap-2 rounded-2xl bg-slate-100 font-semibold text-slate-700" @click="close">
                        <IconCamera class="h-5 w-5" />{{ $t('Scan next card') }}
                    </button>
                </div>
            </section>
        </Transition>
    </ScannerLayout>
</template>
