<script setup>
import LoyaltyCardPreview from '@/Components/LoyaltyCardPreview.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { router } from '@inertiajs/vue3';
import { IconBrandApple, IconBrandGoogle, IconClockPause, IconGift } from '@tabler/icons-vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    card: { type: Object, required: true },
    design: { type: Object, required: true },
    wallet: { type: Object, required: true },
});

const active = computed(() => props.card.status === 'active');
const filled = computed(() => Math.min(props.card.stamps_count, props.card.stamps_required));
const hasWallet = computed(() => props.wallet.apple_url || props.wallet.google_url);

// ---- refresh when the customer comes back to the page (e.g. after a stamp at the counter) ----
const popIndex = ref(null); // index of the stamp that just arrived; animates in once
let checking = false;

async function refresh() {
    if (document.visibilityState !== 'visible' || checking) return;
    checking = true;
    try {
        const res = await fetch(props.card.state_url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (!res.ok) return;
        const state = await res.json();
        const changed = ['stamps_count', 'stamps_required', 'rewards_available', 'status'].some((k) => state[k] !== props.card[k]);
        if (!changed) return;

        const before = props.card.stamps_count;
        router.reload({
            only: ['card', 'design', 'wallet'],
            onSuccess: () => {
                popIndex.value = props.card.stamps_count > before ? props.card.stamps_count - 1 : null;
            },
        });
    } catch {
        // Offline or similar: keep showing what we have.
    } finally {
        checking = false;
    }
}

onMounted(() => document.addEventListener('visibilitychange', refresh));
onBeforeUnmount(() => document.removeEventListener('visibilitychange', refresh));
</script>

<template>
    <PublicLayout :title="design.businessName">
        <div class="flex flex-1 flex-col">
            <header class="mt-4 text-center">
                <p class="text-sm text-slate-500">{{ $t('Hi :name', { name: card.first_name }) }}</p>
                <h1 class="mt-1 text-xl font-semibold tracking-tight text-slate-900">{{ card.program_name || design.businessName }}</h1>
            </header>

            <div class="mt-6">
                <LoyaltyCardPreview
                    :design="design"
                    :strip-url="card.strip_url"
                    :stamps-count="card.stamps_count"
                    :stamps-required="card.stamps_required"
                    :rewards-available="card.rewards_available"
                    :reward-title="card.reward_title || ''"
                    :program-name="card.program_name || ''"
                    :display-code="card.display_code"
                    :qr-svg="card.qr_svg"
                    :class="{ 'opacity-60 grayscale': !active }"
                />
            </div>

            <!-- Progress -->
            <section class="mt-7 text-center" aria-live="polite">
                <div class="flex flex-wrap justify-center gap-1.5" dir="ltr" aria-hidden="true">
                    <span
                        v-for="n in card.stamps_required"
                        :key="n + '-' + (n - 1 === popIndex ? 'pop' : '')"
                        class="h-2.5 w-2.5 rounded-full"
                        :class="[n <= filled ? '' : 'bg-slate-200', n - 1 === popIndex ? 'stamp-pop' : '']"
                        :style="n <= filled ? { background: design.background } : null"
                    />
                </div>
                <p class="mx-auto mt-3 max-w-xs text-base font-medium leading-snug text-slate-800">
                    <IconGift v-if="card.rewards_available > 0" class="-mt-0.5 me-1 inline h-5 w-5 text-emerald-600" />{{ card.progress }}
                </p>
                <p v-if="active" class="mt-1 text-sm text-slate-500">{{ $t('Show the QR code at the counter to collect a stamp.') }}</p>
            </section>

            <!-- Not usable right now -->
            <div v-if="!active" class="mt-6 flex items-start gap-3 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200">
                <IconClockPause class="mt-0.5 h-5 w-5 shrink-0" />
                <p>{{ card.status === 'expired' ? $t('This card has expired.') : $t('This card is paused. Please ask the staff for help.') }}</p>
            </div>

            <!-- Wallet buttons -->
            <section v-if="active" class="mt-8">
                <div v-if="hasWallet" class="mx-auto flex max-w-[300px] flex-col items-stretch gap-3">
                    <a v-if="wallet.apple_url" :href="wallet.apple_url" class="block" :aria-label="$t('Add to Apple Wallet')">
                        <img v-if="wallet.badges?.apple" :src="wallet.badges.apple" :alt="$t('Add to Apple Wallet')" class="mx-auto h-12" />
                        <span v-else class="flex h-12 items-center justify-center gap-2 rounded-xl bg-black px-5 text-[15px] font-medium text-white shadow-sm transition active:scale-[.98]">
                            <IconBrandApple class="h-5 w-5" />{{ $t('Add to Apple Wallet') }}
                        </span>
                    </a>
                    <a v-if="wallet.google_url" :href="wallet.google_url" class="block" :aria-label="$t('Add to Google Wallet')">
                        <img v-if="wallet.badges?.google" :src="wallet.badges.google" :alt="$t('Add to Google Wallet')" class="mx-auto h-12" />
                        <span v-else class="flex h-12 items-center justify-center gap-2 rounded-xl bg-slate-900 px-5 text-[15px] font-medium text-white shadow-sm transition active:scale-[.98]">
                            <IconBrandGoogle class="h-5 w-5" />{{ $t('Add to Google Wallet') }}
                        </span>
                    </a>
                </div>
                <p v-else class="mx-auto max-w-xs text-center text-sm text-slate-500">
                    {{ $t('Bookmark this page or add it to your home screen to keep your card handy.') }}
                </p>
            </section>

            <details v-if="card.reward_description || card.terms" class="mt-8 rounded-xl bg-white px-4 py-3 text-sm text-slate-600 ring-1 ring-slate-900/5">
                <summary class="cursor-pointer font-medium text-slate-800">{{ $t('Reward details') }}</summary>
                <p v-if="card.reward_description" class="mt-2 whitespace-pre-line">{{ card.reward_description }}</p>
                <p v-if="card.terms" class="mt-2 whitespace-pre-line text-xs text-slate-400">{{ card.terms }}</p>
            </details>

            <p class="tabular mt-auto pt-10 text-center text-xs text-slate-400" dir="ltr">{{ card.display_code }}</p>
        </div>
    </PublicLayout>
</template>

<style scoped>
.stamp-pop {
    animation: stamp-pop 520ms cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
@keyframes stamp-pop {
    from {
        transform: scale(0.6);
        opacity: 0.4;
    }
    to {
        transform: scale(1);
        opacity: 1;
    }
}
@media (prefers-reduced-motion: reduce) {
    .stamp-pop {
        animation: none;
    }
}
</style>
