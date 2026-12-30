<script setup lang="ts">
import { computed, type Component } from 'vue';
import ClinicNavIcon, { type ClinicNavIconName } from '@/Components/ClinicNavIcon.vue';

type StatTone = 'default' | 'primary' | 'success' | 'warning' | 'danger';
type StatVariant = 'default' | 'hero';

const props = withDefaults(
    defineProps<{
        title: string;
        value: number | string;
        suffix?: string;
        description?: string;
        tone?: StatTone;
        variant?: StatVariant;
        badge?: string;
        icon?: Component;
        navIcon?: ClinicNavIconName;
        clickable?: boolean;
        active?: boolean;
    }>(),
    {
        tone: 'default',
        variant: 'default',
        clickable: false,
        active: false,
    }
);

const emit = defineEmits<{
    (e: 'click', event: MouseEvent): void;
}>();

const formattedValue = computed(() => {
    if (typeof props.value === 'number') {
        return props.value.toLocaleString('id-ID');
    }
    return props.value;
});

const isHero = computed(() => props.variant === 'hero');

const cardClasses: Record<StatTone, string> = {
    default:
        'border-slate-200/85 bg-white hover:border-slate-300 dark:border-slate-800 dark:bg-[#111827] dark:hover:border-slate-700',
    primary:
        'border-slate-200/85 bg-white hover:border-blue-300/80 dark:border-slate-800 dark:bg-[#111827] dark:hover:border-blue-700/60',
    success:
        'border-slate-200/85 bg-white hover:border-slate-300 dark:border-slate-800 dark:bg-[#111827] dark:hover:border-slate-700',
    warning:
        'border-amber-200/90 bg-amber-50/40 hover:border-amber-300 dark:border-amber-800/60 dark:bg-amber-950/20 dark:hover:border-amber-700/80',
    danger:
        'border-rose-200/90 bg-rose-50/45 hover:border-rose-300 dark:border-rose-800/60 dark:bg-rose-950/25 dark:hover:border-rose-700/80',
};

const barClasses: Record<StatTone, string> = {
    default: 'bg-slate-300/80 dark:bg-slate-600/80',
    primary: 'bg-blue-500/70 dark:bg-blue-400/70',
    success: 'bg-emerald-500/45 dark:bg-emerald-400/40',
    warning: 'bg-amber-500',
    danger: 'bg-rose-500',
};

const iconClasses: Record<StatTone, string> = {
    default: 'text-slate-500 dark:text-slate-400',
    primary: 'text-blue-600 dark:text-sky-400',
    success: 'text-slate-500 dark:text-slate-400',
    warning: 'text-amber-600 dark:text-amber-400',
    danger: 'text-rose-600 dark:text-rose-400',
};

const valueClasses: Record<StatTone, string> = {
    default: 'text-slate-800 dark:text-slate-100',
    primary: 'text-slate-900 dark:text-slate-50',
    success: 'text-slate-700 dark:text-slate-200',
    warning: 'text-amber-700 dark:text-amber-300',
    danger: 'text-rose-600 dark:text-rose-400',
};

function handleClick(event: MouseEvent): void {
    if (props.clickable) {
        emit('click', event);
    }
}
</script>

<template>
    <component
        :is="clickable ? 'button' : 'div'"
        :type="clickable ? 'button' : undefined"
        class="group relative flex h-full w-full flex-col justify-between overflow-hidden rounded-xl border px-4 py-3.5 text-left shadow-xs transition-all duration-150 sm:px-5 sm:py-4"
        :class="[
            isHero
                ? 'border-[#1a437e]/60 bg-gradient-to-br from-[#0f2952] via-[#143970] to-[#0d2448] text-white dark:border-[#1e4682]/60 dark:from-[#0f2240] dark:via-[#142f59] dark:to-[#0c1b33]'
                : cardClasses[tone],
            active
                ? 'border-blue-400/80 ring-2 ring-blue-500/45 dark:border-sky-500/70 dark:ring-sky-400/45'
                : '',
            clickable
                ? isHero
                    ? 'cursor-pointer hover:-translate-y-0.5 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400/60'
                    : 'cursor-pointer hover:-translate-y-0.5 hover:shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500/40'
                : '',
        ]"
        @click="handleClick"
    >
        <!-- Hero subtle architectural accents -->
        <template v-if="isHero">
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_top_right,rgba(56,189,248,0.22),transparent_60%)]"
            />
            <svg
                aria-hidden="true"
                width="16"
                height="16"
                viewBox="0 0 16 16"
                fill="none"
                class="pointer-events-none absolute top-3.5 right-3.5 text-sky-200 opacity-15"
            >
                <path d="M8 0v16M0 8h16" stroke="currentColor" stroke-width="1" />
            </svg>
        </template>

        <!-- Default left status bar -->
        <span
            v-else
            aria-hidden="true"
            class="pointer-events-none absolute inset-y-3 left-0 w-[3px] rounded-r-full"
            :class="barClasses[tone]"
        />

        <!-- Header -->
        <div class="relative z-10 flex items-center justify-between gap-2">
            <div class="flex min-w-0 items-center gap-1.5">
                <slot name="icon">
                    <ClinicNavIcon
                        v-if="navIcon"
                        :name="navIcon"
                        size="sm"
                        :class="isHero ? 'text-sky-300' : iconClasses[tone]"
                    />
                    <component
                        :is="icon"
                        v-else-if="icon"
                        class="shrink-0 text-[14px]"
                        :class="isHero ? 'text-sky-300' : iconClasses[tone]"
                    />
                </slot>
                <span
                    class="truncate text-xs"
                    :class="
                        isHero
                            ? 'tracking-[0.01em] text-sky-100/90'
                            : 'text-slate-600 dark:text-slate-300'
                    "
                >
                    {{ title }}
                </span>
            </div>

            <span
                v-if="isHero && badge"
                class="inline-flex shrink-0 items-center rounded-full border border-white/15 bg-white/10 px-2 py-0.5 text-[10.5px] text-sky-100"
            >
                {{ badge }}
            </span>
        </div>

        <!-- Metric value -->
        <div class="relative z-10 mt-3 flex items-end justify-between gap-2">
            <div class="flex min-w-0 items-baseline gap-1.5">
                <span
                    class="truncate text-[28px] leading-none font-bold tracking-tight tabular-nums sm:text-[32px]"
                    :class="isHero ? 'text-white' : valueClasses[tone]"
                >
                    {{ formattedValue }}
                </span>
                <span
                    v-if="suffix"
                    class="shrink-0 text-xs"
                    :class="isHero ? 'text-sky-200/75' : 'text-slate-400 dark:text-slate-500'"
                >
                    {{ suffix }}
                </span>
            </div>

            <slot name="aside" />
        </div>

        <!-- Footer -->
        <div
            v-if="description || clickable"
            class="relative z-10 mt-3.5 flex items-center justify-between gap-2 border-t pt-2.5 text-[11px]"
            :class="
                isHero
                    ? 'border-white/12 text-sky-100/80'
                    : 'border-slate-100 text-slate-500 dark:border-slate-800/80 dark:text-slate-400'
            "
        >
            <span class="truncate">{{ description }}</span>
            <svg
                v-if="clickable"
                viewBox="0 0 16 16"
                fill="none"
                stroke="currentColor"
                stroke-width="1.6"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
                class="h-3.5 w-3.5 shrink-0 transition-all duration-150 group-hover:translate-x-0.5"
                :class="
                    isHero
                        ? 'text-sky-200/70 group-hover:text-white'
                        : 'text-slate-400 opacity-50 group-hover:text-blue-600 group-hover:opacity-100 dark:text-slate-500 dark:group-hover:text-sky-400'
                "
            >
                <path d="M3.5 8h9" />
                <path d="M8.5 4l4 4-4 4" />
            </svg>
        </div>
    </component>
</template>
