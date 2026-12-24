import { computed, readonly, ref } from 'vue';

const viewportWidth = ref<number>(typeof window !== 'undefined' ? window.innerWidth : 1280);
let initialized = false;

function updateViewportWidth(): void {
    if (typeof window === 'undefined') {
        return;
    }
    viewportWidth.value = window.innerWidth;
}

function ensureInitialized(): void {
    if (initialized || typeof window === 'undefined') {
        return;
    }
    updateViewportWidth();
    window.addEventListener('resize', updateViewportWidth, { passive: true });
    window.addEventListener('orientationchange', updateViewportWidth, { passive: true });
    initialized = true;
}

export function useBreakpoint() {
    ensureInitialized();

    const isPhone = computed(() => viewportWidth.value < 640);
    const isMobile = computed(() => viewportWidth.value < 768);
    const isTablet = computed(() => viewportWidth.value >= 768 && viewportWidth.value < 1024);
    const isCompact = computed(() => viewportWidth.value < 1024);
    const isDesktop = computed(() => viewportWidth.value >= 1024);

    function drawerWidth(desktopPx: number): string | number {
        if (viewportWidth.value < 640) {
            return '100%';
        }
        if (viewportWidth.value < 768) {
            return Math.min(desktopPx, Math.round(viewportWidth.value * 0.9));
        }
        if (viewportWidth.value < 1024) {
            return Math.min(desktopPx, Math.round(viewportWidth.value * 0.82));
        }
        return desktopPx;
    }

    function modalWidth(desktopPx: number): number {
        if (viewportWidth.value < 640) {
            return Math.min(desktopPx, Math.max(280, viewportWidth.value - 24));
        }
        if (viewportWidth.value < 768) {
            return Math.min(desktopPx, Math.max(320, viewportWidth.value - 32));
        }
        return desktopPx;
    }

    return {
        viewportWidth: readonly(viewportWidth),
        isPhone,
        isMobile,
        isTablet,
        isCompact,
        isDesktop,
        drawerWidth,
        modalWidth,
    };
}
