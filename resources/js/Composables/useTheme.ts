import { computed, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { theme as antTheme } from 'ant-design-vue';
import type { SharedPageProps } from '@/Types';

export type ThemeMode = 'light' | 'dark';

const STORAGE_KEY = 'clinic-inventory-theme';
const themeMode = ref<ThemeMode>('light');
let initialized = false;

function applyHtmlClass(mode: ThemeMode): void {
    if (typeof document === 'undefined') {
        return;
    }
    const root = document.documentElement;
    if (mode === 'dark') {
        root.classList.add('dark');
    } else {
        root.classList.remove('dark');
    }
}

export function useTheme() {
    const page = usePage<SharedPageProps>();

    if (!initialized && typeof window !== 'undefined') {
        const userPref = page.props.auth?.user?.preferences?.theme;
        const stored = window.localStorage.getItem(STORAGE_KEY) as ThemeMode | null;

        if (userPref === 'dark' || userPref === 'light') {
            themeMode.value = userPref;
        } else if (stored === 'dark' || stored === 'light') {
            themeMode.value = stored;
        } else if (window.matchMedia('(prefers-color-scheme: dark)').matches) {
            themeMode.value = 'dark';
        }

        applyHtmlClass(themeMode.value);
        initialized = true;
    }

    watch(
        () => page.props.auth?.user?.preferences?.theme,
        (next) => {
            if (next === 'dark' || next === 'light') {
                themeMode.value = next;
                applyHtmlClass(next);
                if (typeof window !== 'undefined') {
                    window.localStorage.setItem(STORAGE_KEY, next);
                }
            }
        }
    );

    const isDark = computed(() => themeMode.value === 'dark');

    const antdThemeConfig = computed(() => ({
        algorithm: isDark.value ? antTheme.darkAlgorithm : antTheme.defaultAlgorithm,
        token: {
            colorPrimary: '#1677ff',
            colorInfo: '#1677ff',
            colorSuccess: '#16a34a',
            colorWarning: '#d97706',
            colorError: '#dc2626',
            borderRadius: 8,
            fontFamily:
                "'Inter', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif",
            fontWeightStrong: 700,
            colorBgLayout: isDark.value ? '#0b1120' : '#f4f6f8',
            colorBgContainer: isDark.value ? '#111827' : '#ffffff',
            colorBgElevated: isDark.value ? '#1f2937' : '#ffffff',
        },
    }));

    function setTheme(mode: ThemeMode, persistServer = true): void {
        themeMode.value = mode;
        applyHtmlClass(mode);
        if (typeof window !== 'undefined') {
            window.localStorage.setItem(STORAGE_KEY, mode);
        }

        if (persistServer && page.props.auth?.user) {
            router.patch(
                route('profile.preferences'),
                { theme: mode },
                {
                    preserveScroll: true,
                    preserveState: true,
                    only: ['auth'],
                }
            );
        }
    }

    function toggleTheme(): void {
        setTheme(isDark.value ? 'light' : 'dark');
    }

    return {
        themeMode,
        isDark,
        antdThemeConfig,
        setTheme,
        toggleTheme,
    };
}
