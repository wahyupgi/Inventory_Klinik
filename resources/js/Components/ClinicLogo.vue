<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        size?: 'sm' | 'md' | 'lg';
    }>(),
    {
        size: 'md',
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
</script>

<template>
    <div
        class="inline-flex shrink-0 select-none items-center justify-center"
        :class="sizeClasses"
    >
        <svg viewBox="0 0 440 440" fill="none" aria-hidden="true" class="h-full w-full">
            <path
                d="M 328.6 54.4 A 201.6 201.6 0 1 0 328.6 385.6 A 183.8 183.8 0 1 1 328.6 54.4 Z"
                class="fill-[#20A7EB] dark:fill-[#38BDF8]"
            />
            <path
                d="M 220 63.5 A 162.9 162.9 0 1 1 220 376.5 A 156.7 156.7 0 1 0 220 63.5 Z"
                class="fill-[#07609A] dark:fill-[#1D8FD4]"
            />
            <rect
                x="186"
                y="117"
                width="68"
                height="206"
                class="fill-[#07609A] dark:fill-[#1D8FD4]"
            />
            <rect
                x="117"
                y="186"
                width="206"
                height="68"
                class="fill-[#07609A] dark:fill-[#1D8FD4]"
            />
        </svg>
    </div>
</template>
