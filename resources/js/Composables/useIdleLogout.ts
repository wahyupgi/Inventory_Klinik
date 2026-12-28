import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import type { SharedPageProps } from '@/Types';

const LAST_ACTIVITY_KEY = 'clinic-inventory-last-activity-at';
const IDLE_LOGOUT_KEY = 'clinic-inventory-idle-logout-at';
const ACTIVITY_THROTTLE_MS = 1000;
const KEEP_ALIVE_INTERVAL_MS = 5 * 60 * 1000;
const CHECK_INTERVAL_NORMAL_MS = 15 * 1000;
const CHECK_INTERVAL_WARNING_MS = 1000;

const ACTIVITY_EVENTS: Array<keyof WindowEventMap> = [
    'mousemove',
    'mousedown',
    'keydown',
    'touchstart',
    'scroll',
    'pointerdown',
];

function formatDuration(minutes: number): string {
    const safeMinutes = Math.max(1, minutes);

    if (safeMinutes < 60) {
        return `${safeMinutes} menit`;
    }

    const hours = Math.floor(safeMinutes / 60);
    const remainingMinutes = safeMinutes % 60;

    if (remainingMinutes === 0) {
        return `${hours} jam`;
    }

    return `${hours} jam ${remainingMinutes} menit`;
}

function readStorageNumber(key: string): number | null {
    try {
        const raw = window.localStorage.getItem(key);
        if (!raw) return null;
        const parsed = Number(raw);
        return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
    } catch {
        return null;
    }
}

function writeStorageValue(key: string, value: string): void {
    try {
        window.localStorage.setItem(key, value);
    } catch {
        // Ignore storage errors (private mode / quota exceeded)
    }
}

function removeStorageValue(key: string): void {
    try {
        window.localStorage.removeItem(key);
    } catch {
        // Ignore storage errors
    }
}

function readXsrfToken(): string | null {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    if (!match?.[1]) {
        return null;
    }

    try {
        return decodeURIComponent(match[1]);
    } catch {
        return null;
    }
}

export function useIdleLogout() {
    const page = usePage<SharedPageProps>();

    const idleTimeoutMinutes = computed(() =>
        Math.max(1, page.props.session?.idle_timeout_minutes ?? 360)
    );
    const timeoutMs = computed(() => idleTimeoutMinutes.value * 60 * 1000);
    const warningSeconds = computed(() => {
        const configured = page.props.session?.warning_seconds ?? 120;
        const maxWarning = Math.max(10, idleTimeoutMinutes.value * 60 - 10);
        return Math.min(maxWarning, Math.max(10, configured));
    });
    const warningMs = computed(() => warningSeconds.value * 1000);
    const timeoutLabel = computed(() => formatDuration(idleTimeoutMinutes.value));

    const warningOpen = ref<boolean>(false);
    const remainingSeconds = ref<number>(warningSeconds.value);
    const extending = ref<boolean>(false);
    const loggingOut = ref<boolean>(false);

    const formattedRemaining = computed(() => {
        const total = Math.max(0, Math.ceil(remainingSeconds.value));
        const minutes = Math.floor(total / 60);
        const seconds = total % 60;
        return `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
    });

    let lastActivityAt = Date.now();
    let lastServerSyncAt = Date.now();
    let lastThrottledWriteAt = 0;
    let tickTimer: ReturnType<typeof setInterval> | null = null;
    let activeTickIntervalMs = 0;
    let keepAliveInFlight = false;
    let fallbackRedirectTimer: ReturnType<typeof setTimeout> | null = null;
    let removeSuccessListener: (() => void) | null = null;

    function redirectToExpiredLogin(): void {
        router.flushAll();
        window.location.assign(route('login', { expired: 1 }));
    }

    function stopTickTimer(): void {
        if (tickTimer) {
            clearInterval(tickTimer);
            tickTimer = null;
            activeTickIntervalMs = 0;
        }
    }

    function ensureTickTimer(intervalMs: number): void {
        if (tickTimer && activeTickIntervalMs === intervalMs) {
            return;
        }
        stopTickTimer();
        activeTickIntervalMs = intervalMs;
        tickTimer = setInterval(evaluateIdleState, intervalMs);
    }

    async function sendKeepAlive(): Promise<boolean> {
        if (keepAliveInFlight || loggingOut.value) {
            return false;
        }

        keepAliveInFlight = true;
        try {
            const headers: Record<string, string> = {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            };
            const xsrfToken = readXsrfToken();
            if (xsrfToken) {
                headers['X-XSRF-TOKEN'] = xsrfToken;
            }

            const response = await window.fetch(route('session.keep-alive'), {
                method: 'POST',
                credentials: 'same-origin',
                headers,
            });

            if (response.status === 401 || response.status === 419) {
                redirectToExpiredLogin();
                return false;
            }

            if (response.ok) {
                lastServerSyncAt = Date.now();
                return true;
            }

            return false;
        } catch {
            return false;
        } finally {
            keepAliveInFlight = false;
        }
    }

    function recordActivity(force = false): void {
        const now = Date.now();
        if (!force && now - lastThrottledWriteAt < ACTIVITY_THROTTLE_MS) {
            return;
        }

        lastActivityAt = now;
        lastThrottledWriteAt = now;
        writeStorageValue(LAST_ACTIVITY_KEY, String(now));
    }

    function performIdleLogout(): void {
        if (loggingOut.value) {
            return;
        }

        loggingOut.value = true;
        warningOpen.value = false;
        stopTickTimer();

        writeStorageValue(IDLE_LOGOUT_KEY, String(Date.now()));
        removeStorageValue(LAST_ACTIVITY_KEY);
        router.flushAll();

        fallbackRedirectTimer = setTimeout(() => {
            redirectToExpiredLogin();
        }, 5000);

        router.post(
            route('logout'),
            { reason: 'idle' },
            {
                preserveState: false,
                preserveScroll: false,
                onError: () => {
                    redirectToExpiredLogin();
                },
            }
        );
    }

    function evaluateIdleState(): void {
        if (loggingOut.value || typeof window === 'undefined') {
            return;
        }

        const storedActivity = readStorageNumber(LAST_ACTIVITY_KEY);
        if (storedActivity && storedActivity > lastActivityAt) {
            lastActivityAt = storedActivity;
        }

        const now = Date.now();
        const elapsed = now - lastActivityAt;
        const remainingMs = timeoutMs.value - elapsed;

        if (remainingMs <= 0) {
            remainingSeconds.value = 0;
            performIdleLogout();
            return;
        }

        if (remainingMs <= warningMs.value) {
            warningOpen.value = true;
            remainingSeconds.value = Math.ceil(remainingMs / 1000);
            ensureTickTimer(CHECK_INTERVAL_WARNING_MS);
            return;
        }

        if (warningOpen.value) {
            warningOpen.value = false;
        }
        remainingSeconds.value = Math.ceil(remainingMs / 1000);
        ensureTickTimer(CHECK_INTERVAL_NORMAL_MS);

        if (
            lastActivityAt > lastServerSyncAt &&
            now - lastServerSyncAt >= KEEP_ALIVE_INTERVAL_MS
        ) {
            void sendKeepAlive();
        }
    }

    function handlePassiveActivity(): void {
        if (warningOpen.value || loggingOut.value) {
            return;
        }
        recordActivity(false);
    }

    function handleVisibilityChange(): void {
        if (document.visibilityState === 'visible') {
            evaluateIdleState();
        }
    }

    function handleWindowFocus(): void {
        evaluateIdleState();
    }

    function handleStorageEvent(event: StorageEvent): void {
        if (event.key === IDLE_LOGOUT_KEY && event.newValue) {
            if (!loggingOut.value) {
                loggingOut.value = true;
                warningOpen.value = false;
                stopTickTimer();
                redirectToExpiredLogin();
            }
            return;
        }

        if (event.key === LAST_ACTIVITY_KEY && event.newValue) {
            const parsed = Number(event.newValue);
            if (!Number.isFinite(parsed) || parsed <= lastActivityAt) {
                return;
            }
            lastActivityAt = parsed;
            const remainingMs = timeoutMs.value - (Date.now() - lastActivityAt);
            if (remainingMs > warningMs.value && warningOpen.value) {
                warningOpen.value = false;
                remainingSeconds.value = Math.ceil(remainingMs / 1000);
                ensureTickTimer(CHECK_INTERVAL_NORMAL_MS);
            }
        }
    }

    async function extendSession(): Promise<void> {
        if (extending.value || loggingOut.value) {
            return;
        }

        extending.value = true;
        try {
            const ok = await sendKeepAlive();
            if (ok) {
                recordActivity(true);
                warningOpen.value = false;
                remainingSeconds.value = Math.ceil(timeoutMs.value / 1000);
                ensureTickTimer(CHECK_INTERVAL_NORMAL_MS);
            }
        } finally {
            extending.value = false;
        }
    }

    function logoutNow(): void {
        performIdleLogout();
    }

    function broadcastManualLogout(): void {
        stopTickTimer();
        removeStorageValue(LAST_ACTIVITY_KEY);
    }

    watch(warningOpen, (isOpen) => {
        if (loggingOut.value) {
            return;
        }
        ensureTickTimer(isOpen ? CHECK_INTERVAL_WARNING_MS : CHECK_INTERVAL_NORMAL_MS);
    });

    onMounted(() => {
        if (typeof window === 'undefined') {
            return;
        }

        const now = Date.now();
        lastActivityAt = now;
        lastServerSyncAt = now;
        lastThrottledWriteAt = now;
        writeStorageValue(LAST_ACTIVITY_KEY, String(now));

        for (const eventName of ACTIVITY_EVENTS) {
            window.addEventListener(eventName, handlePassiveActivity, { passive: true });
        }
        document.addEventListener('visibilitychange', handleVisibilityChange);
        window.addEventListener('focus', handleWindowFocus);
        window.addEventListener('storage', handleStorageEvent);

        removeSuccessListener = router.on('success', () => {
            lastServerSyncAt = Date.now();
            if (!warningOpen.value && !loggingOut.value) {
                recordActivity(true);
            }
        });

        ensureTickTimer(CHECK_INTERVAL_NORMAL_MS);
    });

    onUnmounted(() => {
        stopTickTimer();
        if (fallbackRedirectTimer) {
            clearTimeout(fallbackRedirectTimer);
            fallbackRedirectTimer = null;
        }

        if (typeof window !== 'undefined') {
            for (const eventName of ACTIVITY_EVENTS) {
                window.removeEventListener(eventName, handlePassiveActivity);
            }
            document.removeEventListener('visibilitychange', handleVisibilityChange);
            window.removeEventListener('focus', handleWindowFocus);
            window.removeEventListener('storage', handleStorageEvent);
        }

        if (removeSuccessListener) {
            removeSuccessListener();
            removeSuccessListener = null;
        }
    });

    return {
        warningOpen,
        remainingSeconds,
        formattedRemaining,
        timeoutLabel,
        extending,
        loggingOut,
        extendSession,
        logoutNow,
        broadcastManualLogout,
    };
}
