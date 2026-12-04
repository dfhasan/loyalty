<script setup>
import InputError from '@/Components/InputError.vue';

/** One business-entered text in English (required where noted) and optional Arabic, side by side. */
const model = defineModel({ type: Object, required: true }); // { en, ar }
const props = defineProps({
    id: { type: String, required: true },
    label: { type: String, required: true },
    hint: { type: String, default: '' },
    required: Boolean,
    textarea: Boolean,
    rows: { type: Number, default: 3 },
    maxlength: { type: Number, default: null },
    errors: { type: Object, default: () => ({}) }, // form.errors
    field: { type: String, required: true }, // error key prefix, e.g. "name"
});

const languages = [
    { code: 'en', tag: 'EN', dir: 'ltr', name: 'English' },
    { code: 'ar', tag: 'ع', dir: 'rtl', name: 'العربية' },
];

const fieldClass = 'block w-full rounded-lg border-slate-300 pe-10 text-sm shadow-sm placeholder:text-slate-300 focus:border-brand-500 focus:ring-brand-500';
const fieldAttrs = (lang) => ({
    dir: lang.dir,
    lang: lang.code,
    maxlength: props.maxlength ?? undefined,
    required: props.required && lang.code === 'en',
    'aria-label': `${props.label} (${lang.name})`,
});
</script>

<template>
    <fieldset>
        <legend class="flex items-baseline gap-2 text-sm font-medium text-slate-700">
            {{ label }}
            <span v-if="hint" class="text-xs font-normal text-slate-400">{{ hint }}</span>
        </legend>
        <div class="mt-1.5 grid gap-2 sm:grid-cols-2">
            <div v-for="lang in languages" :key="lang.code">
                <!-- dir on the wrapper keeps the language tag at the end of each field's own writing direction -->
                <div class="relative" :dir="lang.dir">
                    <span
                        class="pointer-events-none absolute end-2 top-2 z-[1] rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-500"
                        :title="lang.name"
                        aria-hidden="true"
                    >{{ lang.tag }}</span>
                    <!-- Plain elements, not <component :is>: v-model on a dynamic component binds
                         modelValue instead of the native value, so typing would never reach the form. -->
                    <textarea
                        v-if="textarea"
                        :id="`${id}-${lang.code}`"
                        v-model="model[lang.code]"
                        :rows="rows"
                        v-bind="fieldAttrs(lang)"
                        :placeholder="lang.code === 'ar' ? $t('Arabic (optional)') : ''"
                        :class="[fieldClass, { 'font-arabic': lang.code === 'ar', 'border-rose-300': errors[`${field}.${lang.code}`] }]"
                    />
                    <input
                        v-else
                        :id="`${id}-${lang.code}`"
                        v-model="model[lang.code]"
                        type="text"
                        v-bind="fieldAttrs(lang)"
                        :placeholder="lang.code === 'ar' ? $t('Arabic (optional)') : ''"
                        :class="[fieldClass, { 'font-arabic': lang.code === 'ar', 'border-rose-300': errors[`${field}.${lang.code}`] }]"
                    />
                </div>
                <InputError class="mt-1" :message="errors[`${field}.${lang.code}`]" />
            </div>
        </div>
    </fieldset>
</template>
