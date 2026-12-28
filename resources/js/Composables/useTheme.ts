import { computed, nextTick, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { theme as antTheme } from 'ant-design-vue';
import type { SharedPageProps } from '@/Types';

export type ThemeMode = 'light' | 'dark';

interface ViewTransitionLike {
    ready: Promise<void>;
    finished: Promise<void>;
}

const STORAGE_KEY = 'clinic-inventory-theme';
const themeMode = ref<ThemeMode>('light');
let initialized = false;
let activeTransitionId = 0;
let fallbackTimer: ReturnType<typeof setTimeout> | null = null;
let pendingServerPatches = 0;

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

function applyThemeState(mode: ThemeMode): void {
    themeMode.value = mode;
    applyHtmlClass(mode);
    if (typeof window !== 'undefined') {
        window.localStorage.setItem(STORAGE_KEY, mode);
    }
}

function resolveTransitionOrigin(event?: Event): { x: number; y: number } {
    if (
        event &&
        'clientX' in event &&
        'clientY' in event &&
        typeof event.clientX === 'number' &&
        typeof event.clientY === 'number' &&
        (event.clientX !== 0 || event.clientY !== 0)
    ) {
        return { x: event.clientX, y: event.clientY };
    }

    const candidates = [event?.currentTarget, event?.target];
    for (const candidate of candidates) {
        if (candidate instanceof Element) {
            const rect = candidate.getBoundingClientRect();
            if (rect.width > 0 || rect.height > 0) {
                return {
                    x: rect.left + rect.width / 2,
                    y: rect.top + rect.height / 2,
                };
            }
        }
    }

    return {
        x: window.innerWidth / 2,
        y: window.innerHeight / 2,
    };
}

function animateThemeChange(mode: ThemeMode, event?: Event): void {
    if (typeof document === 'undefined' || typeof window === 'undefined') {
        applyThemeState(mode);
        return;
    }

    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (prefersReducedMotion) {
        applyThemeState(mode);
        return;
    }

    const startViewTransition = (
        document as Document & {
            startViewTransition?: (callback: () => void | Promise<void>) => ViewTransitionLike;
        }
    ).startViewTransition?.bind(document);

    if (startViewTransition) {
        if (fallbackTimer) {
            clearTimeout(fallbackTimer);
            fallbackTimer = null;
        }
        document.documentElement.classList.remove('theme-transitioning');

        const { x, y } = resolveTransitionOrigin(event);
        const endRadius = Math.hypot(
            Math.max(x, window.innerWidth - x),
            Math.max(y, window.innerHeight - y)
        );

        const transitionId = ++activeTransitionId;
        document.documentElement.classList.add('theme-view-transitioning');

        const transition = startViewTransition(async () => {
            applyThemeState(mode);
            await nextTick();
        });

        transition.ready
            .then(() => {
                document.documentElement.animate(
                    {
                        clipPath: [
                            `circle(0px at ${x}px ${y}px)`,
                            `circle(${endRadius}px at ${x}px ${y}px)`,
                        ],
                    },
                    {
                        duration: 480,
                        easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
                        pseudoElement: '::view-transition-new(root)',
                    }
                );
            })
            .catch(() => {});

        transition.finished
            .catch(() => {})
            .finally(() => {
                if (activeTransitionId === transitionId) {
                    document.documentElement.classList.remove('theme-view-transitioning');
                }
            });

        return;
    }

    if (fallbackTimer) {
        clearTimeout(fallbackTimer);
        fallbackTimer = null;
    }

    document.documentElement.classList.add('theme-transitioning');
    applyThemeState(mode);
    fallbackTimer = setTimeout(() => {
        document.documentElement.classList.remove('theme-transitioning');
        fallbackTimer = null;
    }, 360);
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
            if (
                pendingServerPatches === 0 &&
                (next === 'dark' || next === 'light') &&
                next !== themeMode.value
            ) {
                applyThemeState(next);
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

    function setTheme(mode: ThemeMode, persistServer = true, event?: Event): void {
        if (mode === themeMode.value) {
            return;
        }

        animateThemeChange(mode, event);

        if (persistServer && page.props.auth?.user) {
            pendingServerPatches++;
            router.patch(
                route('profile.preferences'),
                { theme: mode },
                {
                    preserveScroll: true,
                    preserveState: true,
                    only: ['auth'],
                    onFinish: () => {
                        pendingServerPatches = Math.max(0, pendingServerPatches - 1);
                    },
                }
            );
        }
    }

    function toggleTheme(event?: Event): void {
        setTheme(isDark.value ? 'light' : 'dark', true, event);
    }

    return {
        themeMode,
        isDark,
        antdThemeConfig,
        setTheme,
        toggleTheme,
    };
}
