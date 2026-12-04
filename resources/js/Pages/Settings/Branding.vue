<script setup>
import CardStyleEditor from '@/Components/CardStyleEditor.vue';
import InputError from '@/Components/InputError.vue';
import LoyaltyCardPreview from '@/Components/LoyaltyCardPreview.vue';
import ImageUpload from '@/Components/ui/ImageUpload.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { useStripPreview } from '@/Composables/useStripPreview';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { useForm } from '@inertiajs/vue3';
import { IconBrandApple, IconBrandGoogle, IconX } from '@tabler/icons-vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    business: { type: Object, required: true },
    sample: { type: Object, required: true },
    presets: { type: Object, required: true },
    icons: { type: Array, required: true },
    timezones: { type: Array, required: true },
});

const form = useForm({
    name: props.business.name,
    theme_preset: props.business.theme_preset ?? 'custom',
    background_color: props.business.background_color,
    foreground_color: props.business.foreground_color,
    label_color: props.business.label_color,
    stamp_icon: props.business.stamp_icon ?? 'check',
    default_locale: props.business.default_locale ?? 'en',
    timezone: props.business.timezone ?? 'UTC',
    contact_email: props.business.contact_email ?? '',
    contact_phone: props.business.contact_phone ?? '',
    logo: null,
    icon: null,
    stamp_icon_file: null,
    remove_logo: false,
    remove_icon: false,
    remove_stamp_icon: false,
});

// Choosing a new file cancels a pending removal of the old one.
for (const [file, flag] of [['logo', 'remove_logo'], ['icon', 'remove_icon'], ['stamp_icon_file', 'remove_stamp_icon']]) {
    watch(() => form[file], (value) => value && (form[flag] = false));
}

function submit() {
    form.post(route('branding.update'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => form.reset('logo', 'icon', 'stamp_icon_file', 'remove_logo', 'remove_icon', 'remove_stamp_icon'),
    });
}

// The URL shown for an image slot: none when removal is pending.
const current = (url, flag) => (form[flag] ? null : url);

// ---- live preview ----------------------------------------------------------------------------------
const objectUrl = ref(null);
watch(() => form.logo, (file) => {
    if (objectUrl.value) URL.revokeObjectURL(objectUrl.value);
    objectUrl.value = file ? URL.createObjectURL(file) : null;
});
onBeforeUnmount(() => objectUrl.value && URL.revokeObjectURL(objectUrl.value));

const valid = (hex) => (/^#[0-9A-Fa-f]{6}$/.test(hex ?? '') ? hex : null);
const required = props.sample.stamps_required;
const previewStamps = ref(Math.max(1, Math.round(required * 0.6)));
const platform = ref('apple');

const stripUrl = useStripPreview(() => ({
    stamps: previewStamps.value,
    stamps_required: required,
    background: valid(form.background_color),
    foreground: valid(form.foreground_color),
    label: valid(form.label_color),
    icon: form.stamp_icon,
}));

const design = computed(() => ({
    background: valid(form.background_color) ?? props.business.background_color,
    foreground: valid(form.foreground_color) ?? props.business.foreground_color,
    label: valid(form.label_color) ?? props.business.label_color,
    logoUrl: objectUrl.value ?? current(props.business.logo_url, 'remove_logo'),
    businessName: form.name,
}));

const input = 'mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
const section = 'rounded-xl bg-white p-6 shadow-card ring-1 ring-slate-900/5';
const localeNames = { en: 'English', ar: 'العربية' };
</script>

<template>
    <AdminLayout :title="$t('Brand & card')">
        <PageHeader :title="$t('Brand & card')" :description="$t('How your loyalty card looks in Apple Wallet and Google Wallet. Every program uses these unless it sets its own colours.')" />

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_380px]">
            <form class="space-y-6" novalidate @submit.prevent="submit">
                <section :class="section">
                    <h2 class="text-base font-semibold text-slate-900">{{ $t('Business') }}</h2>
                    <div class="mt-5 grid gap-5 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label for="name" class="block text-sm font-medium text-slate-700">{{ $t('Business name') }}</label>
                            <input id="name" v-model="form.name" type="text" maxlength="120" required :class="input" />
                            <InputError class="mt-1" :message="form.errors.name" />
                        </div>
                        <div>
                            <label for="contact_email" class="block text-sm font-medium text-slate-700">{{ $t('Contact email') }}</label>
                            <input id="contact_email" v-model="form.contact_email" type="email" dir="ltr" :class="input" />
                            <InputError class="mt-1" :message="form.errors.contact_email" />
                        </div>
                        <div>
                            <label for="contact_phone" class="block text-sm font-medium text-slate-700">{{ $t('Contact phone') }}</label>
                            <input id="contact_phone" v-model="form.contact_phone" type="tel" dir="ltr" :class="input" />
                            <InputError class="mt-1" :message="form.errors.contact_phone" />
                        </div>
                        <div>
                            <label for="default_locale" class="block text-sm font-medium text-slate-700">{{ $t('Default card language') }}</label>
                            <select id="default_locale" v-model="form.default_locale" :class="input">
                                <option v-for="(label, code) in localeNames" :key="code" :value="code">{{ label }}</option>
                            </select>
                            <InputError class="mt-1" :message="form.errors.default_locale" />
                        </div>
                        <div>
                            <label for="timezone" class="block text-sm font-medium text-slate-700">{{ $t('Time zone') }}</label>
                            <select id="timezone" v-model="form.timezone" dir="ltr" :class="input">
                                <option v-for="tz in timezones" :key="tz" :value="tz">{{ tz }}</option>
                            </select>
                            <InputError class="mt-1" :message="form.errors.timezone" />
                        </div>
                    </div>
                </section>

                <section :class="section">
                    <h2 class="text-base font-semibold text-slate-900">{{ $t('Images') }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $t('PNG with a transparent background looks best. We trim empty edges and resize for you.') }}</p>
                    <div class="mt-5 space-y-5">
                        <div v-for="img in [
                            { file: 'logo', flag: 'remove_logo', url: business.logo_url, label: 'Logo', hint: 'Wide logos work best, shown at the top of the card.' },
                            { file: 'icon', flag: 'remove_icon', url: business.icon_url, label: 'Notification icon', hint: 'Square. Shown on lock-screen notifications. Your logo is used if empty.' },
                            { file: 'stamp_icon_file', flag: 'remove_stamp_icon', url: business.stamp_icon_url, label: 'Custom stamp', hint: 'Square. Replaces the stamp icon below.' },
                        ]" :key="img.file">
                            <ImageUpload
                                v-model="form[img.file]"
                                :label="$t(img.label)"
                                :hint="$t(img.hint)"
                                :current-url="current(img.url, img.flag)"
                                :dark="img.file !== 'logo'"
                            />
                            <div class="mt-1 flex items-center gap-3 text-xs">
                                <button
                                    v-if="img.url && !form[img.file] && !form[img.flag]"
                                    type="button"
                                    class="inline-flex items-center gap-1 font-medium text-rose-600 hover:text-rose-700"
                                    @click="form[img.flag] = true"
                                ><IconX class="h-3.5 w-3.5" />{{ $t('Remove current image') }}</button>
                                <button
                                    v-if="form[img.flag]"
                                    type="button"
                                    class="font-medium text-slate-600 hover:text-slate-800"
                                    @click="form[img.flag] = false"
                                >{{ $t('Undo') }}</button>
                            </div>
                            <InputError class="mt-1" :message="form.errors[img.file]" />
                        </div>
                    </div>
                </section>

                <section :class="section">
                    <h2 class="text-base font-semibold text-slate-900">{{ $t('Card look') }}</h2>
                    <div class="mt-5">
                        <CardStyleEditor
                            :form="form"
                            :presets="presets"
                            :icons="icons"
                            preset-field="theme_preset"
                            :custom-stamp-url="current(business.stamp_icon_url, 'remove_stamp_icon')"
                        />
                    </div>
                </section>

                <div class="sticky bottom-0 z-10 flex items-center justify-end gap-3 rounded-xl bg-white/90 px-4 py-3 shadow-card ring-1 ring-slate-900/5 backdrop-blur">
                    <span v-if="form.isDirty" class="me-auto text-sm text-slate-500">{{ $t('Unsaved changes') }}</span>
                    <span v-if="form.progress" class="tabular text-xs text-slate-500" dir="ltr">{{ form.progress.percentage }}%</span>
                    <button
                        type="submit"
                        class="rounded-lg bg-brand-600 px-5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 disabled:opacity-60"
                        :disabled="form.processing"
                    >{{ $t('Save changes') }}</button>
                </div>
            </form>

            <aside class="lg:sticky lg:top-6">
                <div class="rounded-2xl bg-gradient-to-b from-slate-100 to-slate-200/60 p-5 ring-1 ring-slate-900/5">
                    <div class="mb-5 flex items-center justify-between">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ $t('Live preview') }}</p>
                        <div class="flex rounded-lg bg-white p-0.5 shadow-sm ring-1 ring-slate-900/5" role="radiogroup" :aria-label="$t('Wallet')">
                            <button
                                v-for="opt in [{ key: 'apple', icon: IconBrandApple, label: 'Apple' }, { key: 'google', icon: IconBrandGoogle, label: 'Google' }]"
                                :key="opt.key"
                                type="button"
                                role="radio"
                                :aria-checked="platform === opt.key"
                                class="inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-xs font-medium transition"
                                :class="platform === opt.key ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900'"
                                @click="platform = opt.key"
                            >
                                <component :is="opt.icon" class="h-3.5 w-3.5" />
                                {{ opt.label }}
                            </button>
                        </div>
                    </div>
                    <LoyaltyCardPreview
                        :design="design"
                        :strip-url="stripUrl"
                        :stamps-count="previewStamps"
                        :stamps-required="required"
                        :reward-title="sample.reward_title"
                        :program-name="form.name"
                        :platform="platform"
                    />
                    <div class="mt-6">
                        <label for="preview-stamps" class="flex justify-between text-xs font-medium text-slate-600">
                            <span>{{ $t('Preview stamps') }}</span>
                            <span class="tabular" dir="ltr">{{ previewStamps }} / {{ required }}</span>
                        </label>
                        <input id="preview-stamps" v-model.number="previewStamps" type="range" min="0" :max="required" class="mt-2 w-full accent-brand-600" />
                    </div>
                </div>
                <p class="mt-3 px-1 text-xs text-slate-500">{{ $t('Saving updates every card already in a wallet.') }}</p>
            </aside>
        </div>
    </AdminLayout>
</template>
