<script setup lang="ts">
defineOptions({
    inheritAttrs: false,
});

withDefaults(
    defineProps<{
        title: string;
        tone?: 'info' | 'edit' | 'danger' | 'success' | 'neutral';
        disabled?: boolean;
    }>(),
    {
        tone: 'info',
        disabled: false,
    }
);

const toneClasses: Record<string, string> = {
    info: 'border-blue-200/80 bg-blue-50/90 text-blue-600 hover:border-blue-600 hover:bg-blue-600 hover:text-white hover:shadow-xs dark:border-blue-800/60 dark:bg-blue-950/60 dark:text-blue-400 dark:hover:border-blue-500 dark:hover:bg-blue-500 dark:hover:text-white',
    edit: 'border-amber-200/80 bg-amber-50/90 text-amber-600 hover:border-amber-500 hover:bg-amber-500 hover:text-white hover:shadow-xs dark:border-amber-800/60 dark:bg-amber-950/60 dark:text-amber-400 dark:hover:border-amber-500 dark:hover:bg-amber-500 dark:hover:text-white',
    danger: 'border-rose-200/80 bg-rose-50/90 text-rose-600 hover:border-rose-600 hover:bg-rose-600 hover:text-white hover:shadow-xs dark:border-rose-800/60 dark:bg-rose-950/60 dark:text-rose-400 dark:hover:border-rose-500 dark:hover:bg-rose-500 dark:hover:text-white',
    success:
        'border-emerald-200/80 bg-emerald-50/90 text-emerald-600 hover:border-emerald-600 hover:bg-emerald-600 hover:text-white hover:shadow-xs dark:border-emerald-800/60 dark:bg-emerald-950/60 dark:text-emerald-400 dark:hover:border-emerald-500 dark:hover:bg-emerald-500 dark:hover:text-white',
    neutral:
        'border-slate-200 bg-slate-100/90 text-slate-600 hover:border-slate-700 hover:bg-slate-700 hover:text-white hover:shadow-xs dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:border-slate-500 dark:hover:bg-slate-600 dark:hover:text-white',
};
</script>

<template>
    <a-tooltip :title="title">
        <button
            type="button"
            v-bind="$attrs"
            :aria-label="title"
            :disabled="disabled"
            class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg border text-sm transition-all duration-150 active:scale-95 disabled:cursor-not-allowed disabled:opacity-40"
            :class="toneClasses[tone]"
        >
            <slot />
        </button>
    </a-tooltip>
</template>
