<script setup>
import InputError from '@/Components/InputError.vue';
import ColorPicker from '@/Components/ui/ColorPicker.vue';
import { contrastRatio, isHex, nearestCompliant } from '@/lib/contrast';
import { stampIcons } from '@/lib/stampIcons';
import { IconAlertTriangle, IconCheck } from '@tabler/icons-vue';
import { computed } from 'vue';

/**
 * Theme presets, the three card colours with a live WCAG contrast guard, and the stamp icon grid.
 * Shared by Branding (business defaults) and the program editor (per-program overrides).
 * Mutates the given Inertia form in place.
 */
const props = defineProps({
    form: { type: Object, required: true },
    presets: { type: Object, required: true },
    icons: { type: Array, required: true },
    presetField: { type: String, default: null }, // 'theme_preset' on the branding form
    allowInheritIcon: Boolean, // program editor: null icon = use the business icon
    inheritedIcon: { type: String, default: 'check' },
    customStampUrl: { type: String, default: null },
});

const MIN = 4.5;

const activePreset = computed(() => {
    if (props.presetField) return props.form[props.presetField];
    return Object.entries(props.presets).find(([, p]) => p.background === props.form.background_color?.toUpperCase()
        && p.foreground === props.form.foreground_color?.toUpperCase())?.[0] ?? null;
});

function applyPreset(name) {
    const preset = props.presets[name];
    props.form.background_color = preset.background;
    props.form.foreground_color = preset.foreground;
    props.form.label_color = preset.label;
    if (props.presetField) props.form[props.presetField] = name;
}

function markCustom() {
    if (props.presetField) props.form[props.presetField] = 'custom';
}

const checks = computed(() =>
    ['foreground_color', 'label_color'].map((field) => {
        const ratio = contrastRatio(props.form[field], props.form.background_color);
        const ok = ratio >= MIN || !isHex(props.form[field]) || !isHex(props.form.background_color);
        return { field, ratio, ok, suggestion: ok ? null : nearestCompliant(props.form[field], props.form.background_color, MIN) };
    }),
);

function useSuggestion(check) {
    props.form[check.field] = check.suggestion;
    props.form.clearErrors?.(check.field);
    markCustom();
}

const presetLabels = { noir: 'Noir', rose: 'Rose', sage: 'Sage', ocean: 'Ocean', sand: 'Sand', plum: 'Plum' };
const fieldLabels = { background_color: 'Background', foreground_color: 'Text & stamps', label_color: 'Labels' };
</script>

<template>
    <div class="space-y-6">
        <div>
            <p class="text-sm font-medium text-slate-700">{{ $t('Theme') }}</p>
            <div class="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-6">
                <button
                    v-for="(preset, name) in presets"
                    :key="name"
                    type="button"
                    class="group relative overflow-hidden rounded-xl p-0.5 text-start outline-none ring-offset-2 transition focus-visible:ring-2 focus-visible:ring-brand-500"
                    :class="activePreset === name ? 'ring-2 ring-brand-500' : 'ring-1 ring-slate-200 hover:ring-slate-300'"
                    :aria-pressed="activePreset === name"
                    @click="applyPreset(name)"
                >
                    <span class="flex h-14 flex-col justify-between rounded-[10px] p-2" :style="{ background: preset.background }">
                        <span class="flex gap-0.5">
                            <span v-for="i in 3" :key="i" class="h-2 w-2 rounded-full" :style="{ background: i < 3 ? preset.foreground : 'transparent', boxShadow: i === 3 ? `inset 0 0 0 1px ${preset.foreground}66` : '' }" />
                        </span>
                        <span class="text-[11px] font-semibold" :style="{ color: preset.foreground }">{{ $t(presetLabels[name] ?? name) }}</span>
                    </span>
                    <IconCheck v-if="activePreset === name" class="absolute end-1.5 top-1.5 h-3.5 w-3.5 rounded-full bg-white p-0.5 text-brand-600 shadow" />
                </button>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <div v-for="field in ['background_color', 'foreground_color', 'label_color']" :key="field">
                <ColorPicker :id="field" v-model="form[field]" :label="$t(fieldLabels[field])" @update:model-value="markCustom" />
                <InputError class="mt-1" :message="form.errors[field]" />
            </div>
        </div>

        <div class="space-y-2" aria-live="polite">
            <div
                v-for="check in checks"
                :key="check.field"
                class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm"
                :class="check.ok ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900'"
            >
                <component :is="check.ok ? IconCheck : IconAlertTriangle" class="h-4 w-4 shrink-0" />
                <span class="min-w-0 flex-1">
                    {{ $t(fieldLabels[check.field]) }} —
                    <span class="tabular font-semibold" dir="ltr">{{ check.ratio.toFixed(1) }}:1</span>
                    <span v-if="check.ok" class="text-emerald-700/80"> · {{ $t('Easy to read') }}</span>
                    <span v-else> · {{ $t('Needs at least 4.5:1 to be readable') }}</span>
                </span>
                <button
                    v-if="check.suggestion"
                    type="button"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-white px-2 py-1 text-xs font-semibold text-amber-900 shadow-sm ring-1 ring-amber-200 hover:bg-amber-100"
                    @click="useSuggestion(check)"
                >
                    <span class="h-3 w-3 rounded-full ring-1 ring-black/10" :style="{ background: check.suggestion }" />
                    {{ $t('Use :color', { color: check.suggestion }) }}
                </button>
            </div>
        </div>

        <div>
            <p class="text-sm font-medium text-slate-700">{{ $t('Stamp icon') }}</p>
            <div class="mt-2 grid grid-cols-7 gap-2">
                <button
                    v-if="allowInheritIcon"
                    type="button"
                    class="col-span-2 flex h-11 items-center justify-center gap-1.5 rounded-lg text-xs font-medium transition"
                    :class="form.stamp_icon === null ? 'bg-brand-600 text-white shadow' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                    @click="form.stamp_icon = null"
                >
                    <component :is="stampIcons[inheritedIcon]" class="h-4 w-4" />
                    {{ $t('Business default') }}
                </button>
                <button
                    v-for="icon in icons"
                    :key="icon"
                    type="button"
                    class="flex h-11 items-center justify-center rounded-lg transition"
                    :class="form.stamp_icon === icon ? 'shadow ring-2 ring-brand-500' : 'bg-slate-50 text-slate-600 ring-1 ring-slate-200 hover:bg-slate-100'"
                    :style="form.stamp_icon === icon ? { background: form.background_color || '#111827', color: form.foreground_color || '#fff' } : {}"
                    :aria-label="icon"
                    :aria-pressed="form.stamp_icon === icon"
                    @click="form.stamp_icon = icon"
                >
                    <component :is="stampIcons[icon]" class="h-5 w-5" />
                </button>
            </div>
            <p v-if="customStampUrl" class="mt-2 text-xs text-slate-500">{{ $t('Your uploaded stamp replaces the icon on every card.') }}</p>
            <InputError class="mt-1" :message="form.errors.stamp_icon" />
        </div>
    </div>
</template>
