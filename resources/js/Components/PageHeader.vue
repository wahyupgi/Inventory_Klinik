<script setup lang="ts">
defineProps<{
    title: string;
    subtitle?: string;
}>();
</script>

<template>
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="m-0 text-xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">
                {{ title }}
            </h1>
            <p v-if="subtitle" class="mt-1 mb-0 text-sm text-slate-500 dark:text-slate-400">
                {{ subtitle }}
            </p>
        </div>
        <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>
