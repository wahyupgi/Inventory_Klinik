<script setup lang="ts">
defineProps<{
    title: string;
    subtitle?: string;
}>();
</script>

<template>
    <div class="mb-4 flex flex-col gap-3 sm:mb-5 md:flex-row md:items-center md:justify-between">
        <div class="min-w-0 flex-1">
            <h1 class="m-0 text-lg font-semibold tracking-tight text-slate-900 sm:text-xl dark:text-slate-100">
                {{ title }}
            </h1>
            <p v-if="subtitle" class="mt-1 mb-0 text-xs text-slate-500 sm:text-sm dark:text-slate-400">
                {{ subtitle }}
            </p>
        </div>
        <div v-if="$slots.actions" class="flex w-full flex-wrap items-center gap-2 md:w-auto md:shrink-0">
            <slot name="actions" />
        </div>
    </div>
</template>
