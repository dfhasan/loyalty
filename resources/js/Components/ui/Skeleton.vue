<script setup>
defineProps({
    rows: { type: Number, default: 5 },
    cols: { type: Number, default: 4 },
});
</script>

<template>
    <div class="animate-pulse divide-y divide-slate-100" aria-busy="true">
        <div v-for="r in rows" :key="r" class="flex gap-4 px-4 py-4">
            <div v-for="c in cols" :key="c" class="h-4 flex-1 rounded bg-slate-100" :class="c === 1 ? 'max-w-[40%]' : ''" />
        </div>
    </div>
</template>
