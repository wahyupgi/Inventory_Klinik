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
    info: 'border-blue-600 bg-blue-600 text-white shadow-2xs hover:border-blue-700 hover:bg-blue-700 hover:shadow-xs dark:border-blue-500 dark:bg-blue-500 dark:hover:border-blue-400 dark:hover:bg-blue-400',
    edit: 'border-[#07609a] bg-[#07609a] text-white shadow-2xs hover:border-[#054c7a] hover:bg-[#054c7a] hover:shadow-xs dark:border-[#0d74b8] dark:bg-[#0d74b8] dark:hover:border-[#1684cc] dark:hover:bg-[#1684cc]',
    danger: 'border-red-600 bg-red-600 text-white shadow-2xs hover:border-red-700 hover:bg-red-700 hover:shadow-xs dark:border-red-600 dark:bg-red-600 dark:hover:border-red-500 dark:hover:bg-red-500',
    success:
        'border-emerald-600 bg-emerald-600 text-white shadow-2xs hover:border-emerald-700 hover:bg-emerald-700 hover:shadow-xs dark:border-emerald-500 dark:bg-emerald-500 dark:hover:border-emerald-400 dark:hover:bg-emerald-400',
    neutral:
        'border-slate-600 bg-slate-600 text-white shadow-2xs hover:border-slate-700 hover:bg-slate-700 hover:shadow-xs dark:border-slate-600 dark:bg-slate-600 dark:hover:border-slate-500 dark:hover:bg-slate-500',
};
</script>

<template>
    <a-tooltip :title="title" :mouse-enter-delay="0.2">
        <button
            type="button"
            v-bind="$attrs"
            :aria-label="title"
            :disabled="disabled"
            class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg border text-sm transition-colors duration-150 disabled:cursor-not-allowed disabled:opacity-40"
            :class="toneClasses[tone]"
        >
            <slot />
        </button>
    </a-tooltip>
</template>
