<script lang="ts">
export type ClinicNavIconName =
    | 'dashboard'
    | 'visits'
    | 'master-data'
    | 'stocks'
    | 'clinic-supplies'
    | 'restock'
    | 'usage'
    | 'p3k'
    | 'settings'
    | 'sun'
    | 'moon';
</script>

<script setup lang="ts">
withDefaults(
    defineProps<{
        name: ClinicNavIconName;
        size?: 'xs' | 'sm' | 'md';
    }>(),
    {
        size: 'md',
    }
);
</script>

<template>
    <span
        class="anticon clinic-nav-icon"
        :class="`clinic-nav-icon--${size}`"
        aria-hidden="true"
    >
        <svg
            v-if="name === 'dashboard'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
        >
            <rect x="3.5" y="3.5" width="7.2" height="7.2" rx="2.1" fill="currentColor" fill-opacity="0.2" />
            <rect x="3.5" y="13.3" width="7.2" height="7.2" rx="2.1" fill="currentColor" fill-opacity="0.08" />
            <rect x="13.3" y="13.3" width="7.2" height="7.2" rx="2.1" fill="currentColor" fill-opacity="0.2" />
            <path
                d="M16.9 3.1L18.1 5.9L20.9 7.1L18.1 8.3L16.9 11.1L15.7 8.3L12.9 7.1L15.7 5.9L16.9 3.1Z"
                fill="currentColor"
                fill-opacity="0.28"
            />
        </svg>

        <svg
            v-else-if="name === 'visits'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
        >
            <path
                d="M12 20.1C11.6 20.1 4 15.2 4 9.5C4 6.6 6.2 4.4 8.9 4.4C10.5 4.4 11.6 5.2 12 6.2C12.4 5.2 13.5 4.4 15.1 4.4C17.8 4.4 20 6.6 20 9.5C20 15.2 12.4 20.1 12 20.1Z"
                fill="currentColor"
                fill-opacity="0.18"
            />
            <path d="M7.6 12H9.7L10.9 9.7L12.9 14.1L14.2 12H16.4" stroke-width="1.6" />
        </svg>

        <svg
            v-else-if="name === 'master-data'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
        >
            <path
                d="M12 3.6L20 7.7L12 11.8L4 7.7L12 3.6Z"
                fill="currentColor"
                fill-opacity="0.24"
            />
            <path d="M4.2 12.1L12 16.1L19.8 12.1" />
            <path d="M4.2 16.3L12 20.3L19.8 16.3" opacity="0.72" />
        </svg>

        <svg
            v-else-if="name === 'stocks'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
        >
            <path
                d="M12 3.5L19.5 7.5V16.5L12 20.5L4.5 16.5V7.5L12 3.5Z"
                fill="currentColor"
                fill-opacity="0.12"
            />
            <path
                d="M12 3.5L19.5 7.5L12 11.5L4.5 7.5L12 3.5Z"
                fill="currentColor"
                fill-opacity="0.24"
            />
            <path d="M12 11.5V20.5" />
            <path d="M8.3 5.5L15.7 9.5" stroke-width="1.5" opacity="0.85" />
        </svg>

        <svg
            v-else-if="name === 'clinic-supplies'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
        >
            <rect
                x="4.2"
                y="4.2"
                width="15.6"
                height="15.6"
                rx="3"
                fill="currentColor"
                fill-opacity="0.16"
            />
            <path d="M4.2 10.5H19.8" />
            <path d="M9.5 7.4H14.5" stroke-width="1.6" />
            <path d="M12 13.4V17.4" stroke-width="1.75" />
            <path d="M10 15.4H14" stroke-width="1.75" />
        </svg>

        <svg
            v-else-if="name === 'restock'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
        >
            <path
                d="M4.2 13.8V17.4C4.2 18.8 5.3 19.9 6.7 19.9H17.3C18.7 19.9 19.8 18.8 19.8 17.4V13.8H15.6C15.1 15.2 13.7 16.2 12 16.2C10.3 16.2 8.9 15.2 8.4 13.8H4.2Z"
                fill="currentColor"
                fill-opacity="0.22"
            />
            <path d="M12 4V12.5" />
            <path d="M8.6 9.3L12 12.7L15.4 9.3" />
        </svg>

        <svg
            v-else-if="name === 'usage'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
        >
            <path
                d="M4.2 15.2V17.6C4.2 18.9 5.3 20 6.6 20H17.4C18.7 20 19.8 18.9 19.8 17.6V15.2"
                fill="currentColor"
                fill-opacity="0.2"
            />
            <path d="M4.2 15.2H19.8" stroke-opacity="0.32" />
            <path d="M12 14.2V4.5" />
            <path d="M8.3 8.2L12 4.5L15.7 8.2" />
        </svg>

        <svg
            v-else-if="name === 'p3k'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
        >
            <path d="M9 7.2V5.8C9 4.7 9.9 3.8 11 3.8H13C14.1 3.8 15 4.7 15 5.8V7.2" />
            <rect
                x="3.5"
                y="7.2"
                width="17"
                height="12.6"
                rx="3.3"
                fill="currentColor"
                fill-opacity="0.2"
            />
            <path d="M12 10.6V16.4" stroke-width="1.9" />
            <path d="M9.1 13.5H14.9" stroke-width="1.9" />
        </svg>

        <svg
            v-else-if="name === 'settings'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.65"
            stroke-linecap="round"
            stroke-linejoin="round"
        >
            <path
                d="M12 2.5C13.4 2.5 14.3 3.7 15.5 4.1C16.7 4.5 18.1 3.9 19.1 4.9C20.1 5.9 19.5 7.3 19.9 8.5C20.3 9.7 21.5 10.6 21.5 12C21.5 13.4 20.3 14.3 19.9 15.5C19.5 16.7 20.1 18.1 19.1 19.1C18.1 20.1 16.7 19.5 15.5 19.9C14.3 20.3 13.4 21.5 12 21.5C10.6 21.5 9.7 20.3 8.5 19.9C7.3 19.5 5.9 20.1 4.9 19.1C3.9 18.1 4.5 16.7 4.1 15.5C3.7 14.3 2.5 13.4 2.5 12C2.5 10.6 3.7 9.7 4.1 8.5C4.5 7.3 3.9 5.9 4.9 4.9C5.9 3.9 7.3 4.5 8.5 4.1C9.7 3.7 10.6 2.5 12 2.5Z"
                fill="currentColor"
                fill-opacity="0.18"
            />
            <circle cx="12" cy="12" r="3.1" fill="currentColor" fill-opacity="0.14" />
        </svg>

        <svg
            v-else-if="name === 'sun'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
            stroke-linecap="round"
            stroke-linejoin="round"
        >
            <circle cx="12" cy="12" r="4.1" fill="currentColor" fill-opacity="0.28" />
            <path d="M12 2.8V4.8" />
            <path d="M12 19.2V21.2" />
            <path d="M2.8 12H4.8" />
            <path d="M19.2 12H21.2" />
            <path d="M5.5 5.5L6.9 6.9" />
            <path d="M17.1 17.1L18.5 18.5" />
            <path d="M18.5 5.5L17.1 6.9" />
            <path d="M6.9 17.1L5.5 18.5" />
        </svg>

        <svg
            v-else-if="name === 'moon'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
            stroke-linecap="round"
            stroke-linejoin="round"
        >
            <path
                d="M19.6 14.5C18.5 15.1 17.3 15.4 16 15.4C11.9 15.4 8.6 12.1 8.6 8C8.6 6.7 8.9 5.5 9.5 4.4C6.2 5.4 3.8 8.5 3.8 12.1C3.8 16.6 7.4 20.2 11.9 20.2C15.5 20.2 18.6 17.8 19.6 14.5Z"
                fill="currentColor"
                fill-opacity="0.24"
            />
            <path
                d="M17.5 3.4L18.1 5L19.7 5.6L18.1 6.2L17.5 7.8L16.9 6.2L15.3 5.6L16.9 5L17.5 3.4Z"
                fill="currentColor"
                stroke-width="0.9"
            />
            <circle cx="14.2" cy="9.2" r="0.7" fill="currentColor" stroke="none" />
        </svg>
    </span>
</template>
