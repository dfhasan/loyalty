<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { IconCalendarOff, IconGift } from '@tabler/icons-vue';
import { computed, onBeforeUnmount, ref } from 'vue';

const props = defineProps({
    available: Boolean,
    business: { type: Object, required: true },
    program: { type: Object, required: true },
    design: { type: Object, required: true },
});

const page = usePage();
const form = useForm({ name: '', phone: '', email: '', website: '', locale: page.props.locale, marketing_consent: false });
const notice = ref('');

// Non-validation failures come back as plain responses; show them inline instead of Inertia's error modal.
const stopInvalid = router.on('invalid', (event) => {
    const status = event.detail.response.status;
    if (status === 429) {
        event.preventDefault();
        notice.value = 'Too many sign-ups from this network. Please wait a minute and try again.';
    } else if (status === 410) {
        event.preventDefault();
        router.reload();
    }
});
onBeforeUnmount(stopInvalid);

const submit = () => {
    notice.value = '';
    form.locale = page.props.locale;
    form.post(route('join.store', { business: props.business.slug, program: props.program.id }));
};

const initial = computed(() => (props.business.name || '?').trim().charAt(0).toUpperCase());
</script>

<template>
    <PublicLayout :title="$t('Join :business', { business: business.name })">
        <div class="mt-6 overflow-hidden rounded-2xl bg-white shadow-card ring-1 ring-slate-900/5">
            <!-- Brand header -->
            <div class="px-6 pb-6 pt-7" :style="{ background: design.background, color: design.foreground }">
                <div class="flex items-center gap-3">
                    <!-- Without a logo the tile inverts the brand colours, so the initial stays readable on light themes too. -->
                    <div
                        class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-xl ring-1 ring-black/5"
                        :class="{ 'bg-white': business.logo_url }"
                        :style="business.logo_url ? null : { background: design.foreground }"
                    >
                        <img v-if="business.logo_url" :src="business.logo_url" alt="" class="h-full w-full object-contain p-1" />
                        <span v-else class="text-lg font-semibold" :style="{ color: design.background }">{{ initial }}</span>
                    </div>
                    <div class="min-w-0">
                        <div class="truncate text-sm font-medium opacity-90">{{ business.name }}</div>
                        <h1 class="truncate text-xl font-semibold tracking-tight">{{ program.name }}</h1>
                    </div>
                </div>
                <div v-if="program.reward_title" class="mt-5 flex items-center gap-3 rounded-xl bg-white/10 px-4 py-3 ring-1 ring-white/15">
                    <IconGift class="h-5 w-5 shrink-0" :style="{ color: design.label }" />
                    <p class="text-sm leading-snug">
                        {{ $tChoice('Collect :count stamp, get :reward|Collect :count stamps, get :reward', program.stamps_required, { reward: program.reward_title }) }}
                    </p>
                </div>
            </div>

            <div class="px-6 py-6">
                <!-- Program not running -->
                <div v-if="!available" class="py-6 text-center">
                    <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-amber-50 text-amber-600">
                        <IconCalendarOff class="h-6 w-6" />
                    </span>
                    <h2 class="mt-4 text-base font-semibold text-slate-900">{{ $t('This program is not open for sign-ups') }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $t('Ask the staff at :business about their current loyalty program.', { business: business.name }) }}</p>
                </div>

                <form v-else class="space-y-5" novalidate @submit.prevent="submit">
                    <p v-if="program.description" class="text-sm text-slate-600">{{ program.description }}</p>

                    <div>
                        <InputLabel for="name" :value="$t('Your name')" />
                        <TextInput id="name" v-model="form.name" type="text" class="mt-1 block h-12 w-full text-base" required autocomplete="given-name" maxlength="120" />
                        <InputError class="mt-2" :message="form.errors.name" />
                    </div>

                    <div>
                        <InputLabel for="phone" :value="$t('Mobile number')" />
                        <TextInput id="phone" v-model="form.phone" type="tel" inputmode="tel" class="mt-1 block h-12 w-full text-base" dir="ltr" autocomplete="tel" placeholder="+965 5000 0000" maxlength="32" />
                        <InputError class="mt-2" :message="form.errors.phone" />
                    </div>

                    <div>
                        <InputLabel for="email">
                            {{ $t('Email') }} <span class="font-normal text-slate-400">({{ $t('optional') }})</span>
                        </InputLabel>
                        <TextInput id="email" v-model="form.email" type="email" inputmode="email" class="mt-1 block h-12 w-full text-base" dir="ltr" autocomplete="email" maxlength="190" />
                        <InputError class="mt-2" :message="form.errors.email" />
                    </div>

                    <!-- Honeypot: invisible to people and screen readers; bots fill it in. -->
                    <div class="absolute -start-[10000px] h-px w-px overflow-hidden" aria-hidden="true">
                        <label for="website">Website</label>
                        <input id="website" v-model="form.website" type="text" name="website" tabindex="-1" autocomplete="off" />
                    </div>

                    <label class="flex items-start gap-3 text-sm text-slate-600">
                        <input v-model="form.marketing_consent" type="checkbox" class="mt-0.5 h-5 w-5 rounded border-slate-300 text-brand-600 focus:ring-brand-500" />
                        <span>{{ $t('Send me offers from :business', { business: business.name }) }}</span>
                    </label>

                    <p v-if="notice" class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800" role="alert">{{ $t(notice) }}</p>

                    <PrimaryButton class="h-12 w-full justify-center text-base" :loading="form.processing">{{ $t('Get my card') }}</PrimaryButton>

                    <p v-if="program.terms" class="whitespace-pre-line text-xs leading-relaxed text-slate-400">{{ program.terms }}</p>
                </form>
            </div>
        </div>
    </PublicLayout>
</template>
