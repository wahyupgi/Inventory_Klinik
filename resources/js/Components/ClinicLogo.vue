<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        size?: 'sm' | 'md' | 'lg';
        animated?: boolean;
        variant?: 'default' | 'on-dark';
    }>(),
    {
        size: 'md',
        animated: false,
        variant: 'default',
    }
);

const sizeClasses = computed(() => {
    switch (props.size) {
        case 'sm':
            return 'h-9 w-9';
        case 'lg':
            return 'h-16 w-16';
        default:
            return 'h-10 w-10';
    }
});

const outerArcClass = computed(() =>
    props.variant === 'on-dark' ? 'fill-[#7DD3FC]' : 'fill-[#20A7EB] dark:fill-[#38BDF8]'
);

const coreFillClass = computed(() =>
    props.variant === 'on-dark' ? 'fill-white' : 'fill-[#07609A] dark:fill-[#1D8FD4]'
);
</script>

<template>
    <div
        class="inline-flex shrink-0 select-none items-center justify-center"
        :class="[sizeClasses, animated ? 'clinic-logo--animated' : '']"
    >
        <svg viewBox="0 0 440 440" fill="none" aria-hidden="true" class="h-full w-full">
            <path
                d="M 328.6 54.4 A 201.6 201.6 0 1 0 328.6 385.6 A 183.8 183.8 0 1 1 328.6 54.4 Z"
                class="logo-part logo-arc-outer"
                :class="outerArcClass"
            />
            <path
                d="M 220 63.5 A 162.9 162.9 0 1 1 220 376.5 A 156.7 156.7 0 1 0 220 63.5 Z"
                class="logo-part logo-arc-inner"
                :class="coreFillClass"
            />
            <rect
                x="186"
                y="117"
                width="68"
                height="206"
                class="logo-part logo-cross-v"
                :class="coreFillClass"
            />
            <rect
                x="117"
                y="186"
                width="206"
                height="68"
                class="logo-part logo-cross-h"
                :class="coreFillClass"
            />
        </svg>
    </div>
</template>

<style scoped>
.clinic-logo--animated .logo-part {
    transform-box: view-box;
    transform-origin: 220px 220px;
    will-change: transform, opacity;
}

.clinic-logo--animated .logo-arc-outer {
    animation: clinic-logo-arc-outer 520ms cubic-bezier(0.22, 1, 0.36, 1) both;
    transition: transform 360ms cubic-bezier(0.22, 1, 0.36, 1);
}

.clinic-logo--animated .logo-arc-inner {
    animation: clinic-logo-arc-inner 540ms cubic-bezier(0.22, 1, 0.36, 1) 70ms both;
    transition: transform 360ms cubic-bezier(0.22, 1, 0.36, 1);
}

.clinic-logo--animated .logo-cross-v {
    animation: clinic-logo-cross-v 420ms cubic-bezier(0.22, 1, 0.36, 1) 150ms both;
}

.clinic-logo--animated .logo-cross-h {
    animation: clinic-logo-cross-h 420ms cubic-bezier(0.22, 1, 0.36, 1) 210ms both;
}

.clinic-logo--animated:hover .logo-arc-outer {
    transform: rotate(-5deg);
}

.clinic-logo--animated:hover .logo-arc-inner {
    transform: rotate(5deg);
}

@keyframes clinic-logo-arc-outer {
    from {
        opacity: 0;
        transform: rotate(-28deg) scale(0.88);
    }
    to {
        opacity: 1;
        transform: rotate(0deg) scale(1);
    }
}

@keyframes clinic-logo-arc-inner {
    from {
        opacity: 0;
        transform: rotate(22deg) scale(0.9);
    }
    to {
        opacity: 1;
        transform: rotate(0deg) scale(1);
    }
}

@keyframes clinic-logo-cross-v {
    from {
        opacity: 0;
        transform: scaleY(0.15);
    }
    to {
        opacity: 1;
        transform: scaleY(1);
    }
}

@keyframes clinic-logo-cross-h {
    from {
        opacity: 0;
        transform: scaleX(0.15);
    }
    to {
        opacity: 1;
        transform: scaleX(1);
    }
}

@media (prefers-reduced-motion: reduce) {
    .clinic-logo--animated .logo-arc-outer,
    .clinic-logo--animated .logo-arc-inner,
    .clinic-logo--animated .logo-cross-v,
    .clinic-logo--animated .logo-cross-h {
        animation: none;
        transition: none;
    }

    .clinic-logo--animated:hover .logo-arc-outer,
    .clinic-logo--animated:hover .logo-arc-inner {
        transform: none;
    }
}
</style>
