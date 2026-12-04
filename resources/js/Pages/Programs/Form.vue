<script setup>
import CardStyleEditor from '@/Components/CardStyleEditor.vue';
import InputError from '@/Components/InputError.vue';
import LoyaltyCardPreview from '@/Components/LoyaltyCardPreview.vue';
import BilingualInput from '@/Components/ui/BilingualInput.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import { useStripPreview } from '@/Composables/useStripPreview';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { IconArchive, IconArrowLeft, IconBrandApple, IconBrandGoogle, IconPlus, IconTrash } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    program: { type: Object, default: null },
    items: { type: Array, default: () => [] },
    brand: { type: Object, required: true },
    presets: { type: Object, required: true },
    icons: { type: Array, required: true },
});

const editing = computed(() => !!props.program);
const p = props.program ?? {};
const text = (field) => ({ en: p[field]?.en ?? '', ar: p[field]?.ar ?? '' });
const inherits = editing.value ? !p.background_color : true;

const form = useForm({
    name: text('name'),
    description: text('description'),
    reward_title: text('reward_title'),
    reward_description: text('reward_description'),
    terms: text('terms'),
    stamps_required: p.stamps_required ?? 8,
    stamp_cooldown_minutes: p.stamp_cooldown_minutes ?? 60,
    max_stamps_per_day: p.max_stamps_per_day ?? 1,
    reward_validity_days: p.reward_validity_days ?? 90,
    starts_at: p.starts_at ?? '',
    ends_at: p.ends_at ?? '',
    is_active: p.is_active ?? true,
    use_business_colors: inherits,
    background_color: p.background_color ?? props.brand.background_color,
    foreground_color: p.foreground_color ?? props.brand.foreground_color,
    label_color: p.label_color ?? props.brand.label_color,
    stamp_icon: p.stamp_icon ?? null,
});

function submit() {
    const options = { preserveScroll: true };
    const payload = (data) => ({
        ...data,
        max_stamps_per_day: data.max_stamps_per_day === '' ? null : data.max_stamps_per_day,
        reward_validity_days: data.reward_validity_days === '' ? null : data.reward_validity_days,
        starts_at: data.starts_at || null,
        ends_at: data.ends_at || null,
    });
    form.transform(payload);
    if (editing.value) form.put(route('programs.update', props.program.id), options);
    else form.post(route('programs.store'), options);
}

// ---- live preview ----------------------------------------------------------------------------------
const locale = computed(() => usePage().props.locale ?? 'en');
const pick = (value) => (locale.value === 'ar' && value.ar ? value.ar : value.en);
const colors = computed(() => (form.use_business_colors
    ? { background: props.brand.background_color, foreground: props.brand.foreground_color, label: props.brand.label_color }
    : { background: form.background_color, foreground: form.foreground_color, label: form.label_color }));
const required = computed(() => Math.min(50, Math.max(1, Number(form.stamps_required) || 1)));
const previewStamps = ref(Math.max(1, Math.round(required.value * 0.6)));
const shownStamps = computed(() => Math.min(previewStamps.value, required.value));
const platform = ref('apple');

const valid = (hex) => (/^#[0-9A-Fa-f]{6}$/.test(hex ?? '') ? hex : null);
const stripUrl = useStripPreview(() => ({
    program: props.program?.id ?? null,
    stamps: shownStamps.value,
    stamps_required: required.value,
    background: valid(colors.value.background),
    foreground: valid(colors.value.foreground),
    label: valid(colors.value.label),
    icon: form.stamp_icon ?? props.brand.stamp_icon,
}));

const design = computed(() => ({
    ...colors.value,
    logoUrl: props.brand.logo_url,
    businessName: props.brand.name,
}));

// ---- services (items) -----------------------------------------------------------------------------
const newItem = useForm({ name: { en: '', ar: '' } });
function addItem() {
    newItem.post(route('programs.items.store', props.program.id), {
        preserveScroll: true,
        onSuccess: () => newItem.reset(),
    });
}
// Local drafts per item; rebuilt from the server whenever the list changes (add, save, remove).
const editedItems = ref({});
watch(() => props.items, (items) => {
    editedItems.value = Object.fromEntries(items.map((item) => [item.id, { en: item.name.en ?? '', ar: item.name.ar ?? '' }]));
}, { immediate: true });
function saveItem(item, patch = {}) {
    router.put(route('programs.items.update', [props.program.id, item.id]), {
        name: editedItems.value[item.id],
        is_active: item.is_active,
        ...patch,
    }, { preserveScroll: true });
}
const itemToRemove = ref(null);
function removeItem() {
    router.delete(route('programs.items.destroy', [props.program.id, itemToRemove.value.id]), {
        preserveScroll: true,
        onFinish: () => (itemToRemove.value = null),
    });
}

// ---- archive ---------------------------------------------------------------------------------------
const confirmArchive = ref(false);
const archiving = ref(false);
function archive() {
    archiving.value = true;
    router.delete(route('programs.destroy', props.program.id), {
        onFinish: () => {
            archiving.value = false;
            confirmArchive.value = false;
        },
    });
}

const input = 'block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
const section = 'rounded-xl bg-white p-6 shadow-card ring-1 ring-slate-900/5';
const cooldownPresets = [0, 30, 60, 240, 1440];
const cooldownLabel = (m) => (m === 0 ? 'None' : m < 60 ? ':n min' : m < 1440 ? ':n h' : ':n day');
const cooldownValue = (m) => (m === 0 ? 0 : m < 60 ? m : m < 1440 ? m / 60 : m / 1440);
</script>

<template>
    <AdminLayout :title="editing ? pick(form.name) || $t('Edit program') : $t('New program')">
        <PageHeader :title="editing ? pick(form.name) || $t('Edit program') : $t('New program')">
            <template #breadcrumb>
                <Link :href="route('programs.index')" class="mb-1 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-700">
                    <IconArrowLeft class="h-4 w-4 rtl:rotate-180" />
                    {{ $t('Programs') }}
                </Link>
            </template>
            <template v-if="editing" #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium text-rose-700 hover:bg-rose-50"
                    @click="confirmArchive = true"
                >
                    <IconArchive class="h-4 w-4" />
                    {{ $t('Archive') }}
                </button>
            </template>
        </PageHeader>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_380px]">
            <form class="space-y-6" novalidate @submit.prevent="submit">
                <!-- Basics -->
                <section :class="section">
                    <h2 class="text-base font-semibold text-slate-900">{{ $t('Basics') }}</h2>
                    <div class="mt-5 space-y-5">
                        <BilingualInput id="name" v-model="form.name" field="name" :label="$t('Program name')" :errors="form.errors" :maxlength="120" required />
                        <BilingualInput id="description" v-model="form.description" field="description" :label="$t('Short description')" :hint="$t('Shown on the sign-up page')" :errors="form.errors" :maxlength="500" textarea :rows="6" />
                        <label class="flex items-center justify-between gap-4 rounded-lg bg-slate-50 px-4 py-3">
                            <span>
                                <span class="block text-sm font-medium text-slate-800">{{ $t('Active') }}</span>
                                <span class="block text-xs text-slate-500">{{ $t('Paused programs keep their cards but cannot give stamps or take sign-ups.') }}</span>
                            </span>
                            <input v-model="form.is_active" type="checkbox" class="h-5 w-5 rounded border-slate-300 text-brand-600 focus:ring-brand-500" />
                        </label>
                    </div>
                </section>

                <!-- Reward -->
                <section :class="section">
                    <h2 class="text-base font-semibold text-slate-900">{{ $t('Reward') }}</h2>
                    <div class="mt-5 space-y-5">
                        <div class="max-w-xs">
                            <label for="stamps_required" class="block text-sm font-medium text-slate-700">{{ $t('Stamps to earn the reward') }}</label>
                            <input id="stamps_required" v-model.number="form.stamps_required" type="number" min="1" max="50" dir="ltr" :class="[input, 'mt-1 tabular']" />
                            <p v-if="editing && program.cards_count" class="mt-1 text-xs text-slate-500">{{ $t('Changing this never removes stamps customers already have.') }}</p>
                            <InputError class="mt-1" :message="form.errors.stamps_required" />
                        </div>
                        <BilingualInput id="reward_title" v-model="form.reward_title" field="reward_title" :label="$t('Reward')" :hint="$t('e.g. Free coffee')" :errors="form.errors" :maxlength="120" required />
                        <BilingualInput id="reward_description" v-model="form.reward_description" field="reward_description" :label="$t('Reward details')" :errors="form.errors" :maxlength="500" textarea :rows="6" />
                        <div class="max-w-xs">
                            <label for="reward_validity_days" class="block text-sm font-medium text-slate-700">{{ $t('Reward expires after (days)') }}</label>
                            <input id="reward_validity_days" v-model="form.reward_validity_days" type="number" min="1" max="3650" dir="ltr" :placeholder="$t('Never')" :class="[input, 'mt-1 tabular']" />
                            <InputError class="mt-1" :message="form.errors.reward_validity_days" />
                        </div>
                    </div>
                </section>

                <!-- Rules -->
                <section :class="section">
                    <h2 class="text-base font-semibold text-slate-900">{{ $t('Stamp rules') }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $t('These limits stop the same customer being stamped twice by mistake.') }}</p>
                    <div class="mt-5 grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="cooldown" class="block text-sm font-medium text-slate-700">{{ $t('Time between stamps') }}</label>
                            <div class="mt-1 flex flex-wrap gap-1.5">
                                <button
                                    v-for="m in cooldownPresets"
                                    :key="m"
                                    type="button"
                                    class="rounded-md px-2.5 py-1 text-xs font-medium transition"
                                    :class="form.stamp_cooldown_minutes === m ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                                    @click="form.stamp_cooldown_minutes = m"
                                >{{ $t(cooldownLabel(m), { n: cooldownValue(m) }) }}</button>
                            </div>
                            <div class="mt-2 flex items-center gap-2">
                                <input id="cooldown" v-model.number="form.stamp_cooldown_minutes" type="number" min="0" max="10080" dir="ltr" :class="[input, 'tabular w-28']" />
                                <span class="text-sm text-slate-500">{{ $t('minutes') }}</span>
                            </div>
                            <InputError class="mt-1" :message="form.errors.stamp_cooldown_minutes" />
                        </div>
                        <div>
                            <label for="max_per_day" class="block text-sm font-medium text-slate-700">{{ $t('Most stamps per day') }}</label>
                            <input id="max_per_day" v-model="form.max_stamps_per_day" type="number" min="1" max="50" dir="ltr" :placeholder="$t('No limit')" :class="[input, 'mt-1 tabular w-28']" />
                            <InputError class="mt-1" :message="form.errors.max_stamps_per_day" />
                        </div>
                        <div>
                            <label for="starts_at" class="block text-sm font-medium text-slate-700">{{ $t('Starts') }}</label>
                            <input id="starts_at" v-model="form.starts_at" type="datetime-local" dir="ltr" :class="[input, 'mt-1']" />
                            <InputError class="mt-1" :message="form.errors.starts_at" />
                        </div>
                        <div>
                            <label for="ends_at" class="block text-sm font-medium text-slate-700">{{ $t('Ends') }}</label>
                            <input id="ends_at" v-model="form.ends_at" type="datetime-local" dir="ltr" :class="[input, 'mt-1']" />
                            <p class="mt-1 text-xs text-slate-500">{{ $t('Leave empty to run with no end date.') }}</p>
                            <InputError class="mt-1" :message="form.errors.ends_at" />
                        </div>
                    </div>
                </section>

                <!-- Look -->
                <section :class="section">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2 class="text-base font-semibold text-slate-900">{{ $t('Card look') }}</h2>
                            <p class="mt-1 text-sm text-slate-500">{{ $t('Use your brand colours, or give this program its own.') }}</p>
                        </div>
                        <label class="flex shrink-0 items-center gap-2 text-sm text-slate-700">
                            <input v-model="form.use_business_colors" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500" />
                            {{ $t('Use brand colours') }}
                        </label>
                    </div>
                    <div class="mt-5">
                        <CardStyleEditor
                            v-if="!form.use_business_colors"
                            :form="form"
                            :presets="presets"
                            :icons="icons"
                            allow-inherit-icon
                            :inherited-icon="brand.stamp_icon"
                        />
                        <div v-else class="flex items-center gap-3 rounded-lg bg-slate-50 px-4 py-3 text-sm text-slate-600">
                            <span class="flex -space-x-1.5 rtl:space-x-reverse">
                                <span v-for="c in [brand.background_color, brand.foreground_color, brand.label_color]" :key="c" class="h-6 w-6 rounded-full ring-2 ring-white" :style="{ background: c }" />
                            </span>
                            {{ $t('Matches your brand settings.') }}
                            <Link :href="route('branding.edit')" class="ms-auto font-medium text-brand-600 hover:text-brand-700">{{ $t('Edit brand') }}</Link>
                        </div>
                    </div>
                </section>

                <!-- Terms -->
                <section :class="section">
                    <h2 class="text-base font-semibold text-slate-900">{{ $t('Terms') }}</h2>
                    <div class="mt-5">
                        <BilingualInput id="terms" v-model="form.terms" field="terms" :label="$t('Terms and conditions')" :hint="$t('Shown on the back of the card')" :errors="form.errors" :maxlength="2000" textarea :rows="4" />
                    </div>
                </section>

                <div class="sticky bottom-0 z-10 -mx-1 flex items-center justify-end gap-3 rounded-xl bg-white/90 px-4 py-3 shadow-card ring-1 ring-slate-900/5 backdrop-blur">
                    <span v-if="form.isDirty" class="me-auto text-sm text-slate-500">{{ $t('Unsaved changes') }}</span>
                    <Link :href="route('programs.index')" class="rounded-lg px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100">{{ $t('Cancel') }}</Link>
                    <button
                        type="submit"
                        class="rounded-lg bg-brand-600 px-5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 disabled:opacity-60"
                        :disabled="form.processing"
                    >{{ editing ? $t('Save changes') : $t('Create program') }}</button>
                </div>

                <!-- Services: only once the program exists -->
                <section v-if="editing" :class="section">
                    <h2 class="text-base font-semibold text-slate-900">{{ $t('Services') }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $t('Optional. Staff pick one when stamping, so you can see what customers come back for.') }}</p>
                    <ul v-if="items.length" class="mt-5 divide-y divide-slate-100">
                        <li v-for="item in items" :key="item.id" class="flex flex-wrap items-center gap-3 py-3">
                            <input v-model="editedItems[item.id].en" type="text" dir="ltr" :aria-label="$t('Service name (English)')" :class="[input, 'min-w-0 flex-1']" @change="saveItem(item)" />
                            <input v-model="editedItems[item.id].ar" type="text" dir="rtl" lang="ar" :placeholder="$t('Arabic (optional)')" :aria-label="$t('Service name (Arabic)')" :class="[input, 'font-arabic min-w-0 flex-1']" @change="saveItem(item)" />
                            <label class="flex items-center gap-2 text-xs text-slate-600">
                                <input type="checkbox" :checked="item.is_active" class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500" @change="saveItem(item, { is_active: $event.target.checked })" />
                                {{ $t('Active') }}
                            </label>
                            <button type="button" class="rounded-md p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600" :aria-label="$t('Remove')" @click="itemToRemove = item">
                                <IconTrash class="h-4 w-4" />
                            </button>
                        </li>
                    </ul>
                    <div class="mt-4 flex flex-wrap items-start gap-3 border-t border-slate-100 pt-4">
                        <div class="min-w-0 flex-1">
                            <input v-model="newItem.name.en" type="text" dir="ltr" :placeholder="$t('New service, e.g. Haircut')" :aria-label="$t('Service name (English)')" :class="input" @keydown.enter.prevent="addItem" />
                            <InputError class="mt-1" :message="newItem.errors['name.en']" />
                        </div>
                        <input v-model="newItem.name.ar" type="text" dir="rtl" lang="ar" :placeholder="$t('Arabic (optional)')" :aria-label="$t('Service name (Arabic)')" :class="[input, 'font-arabic min-w-0 flex-1']" @keydown.enter.prevent="addItem" />
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
                            :disabled="newItem.processing || !newItem.name.en"
                            @click="addItem"
                        >
                            <IconPlus class="h-4 w-4" />
                            {{ $t('Add') }}
                        </button>
                    </div>
                </section>
            </form>

            <!-- Sticky live preview -->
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
                        :stamps-count="shownStamps"
                        :stamps-required="required"
                        :reward-title="pick(form.reward_title)"
                        :program-name="pick(form.name)"
                        :platform="platform"
                    />
                    <div class="mt-6">
                        <label for="preview-stamps" class="flex justify-between text-xs font-medium text-slate-600">
                            <span>{{ $t('Preview stamps') }}</span>
                            <span class="tabular" dir="ltr">{{ shownStamps }} / {{ required }}</span>
                        </label>
                        <input id="preview-stamps" v-model.number="previewStamps" type="range" min="0" :max="required" class="mt-2 w-full accent-brand-600" />
                    </div>
                </div>
                <p class="mt-3 px-1 text-xs text-slate-500">{{ $t('The stamp strip is drawn by the same code that builds the real pass.') }}</p>
            </aside>
        </div>

        <ConfirmDialog
            :show="confirmArchive"
            :title="$t('Archive this program?')"
            :message="$t('Customers can no longer collect stamps on it, and their wallet cards are closed. This cannot be undone from the dashboard.')"
            :confirm-label="$t('Archive')"
            danger
            :processing="archiving"
            @confirm="archive"
            @close="confirmArchive = false"
        />
        <ConfirmDialog
            :show="!!itemToRemove"
            :title="$t('Remove this service?')"
            :message="$t('Past stamps keep their record.')"
            :confirm-label="$t('Remove')"
            danger
            @confirm="removeItem"
            @close="itemToRemove = null"
        />
    </AdminLayout>
</template>
