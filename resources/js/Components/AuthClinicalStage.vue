<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import ClinicLogo from '@/Components/ClinicLogo.vue';
import { useAuthStage } from '@/Composables/useAuthStage';
import { useTheme } from '@/Composables/useTheme';

interface EditorialPillar {
    id: string;
    step: string;
    eyebrow: string;
    pillarLabel: string;
    description: string;
}

const CYCLE_DURATION_MS = 4500;

const EDITORIAL_PILLARS: readonly EditorialPillar[] = [
    {
        id: 'stocks',
        step: '01',
        eyebrow: 'STOK & BARANG',
        pillarLabel: 'Stok & Obat',
        description:
            'Pantau saldo obat, nomor batch, dan tanggal kadaluarsa secara akurat setiap hari.',
    },
    {
        id: 'p3k',
        step: '02',
        eyebrow: 'KOTAK P3K',
        pillarLabel: 'Kotak P3K',
        description:
            'Kelola kelengkapan isi dan riwayat pengisian ulang kotak P3K di seluruh area pabrik.',
    },
    {
        id: 'visits',
        step: '03',
        eyebrow: 'KUNJUNGAN PASIEN',
        pillarLabel: 'Kunjungan Klinik',
        description:
            'Catat kunjungan pekerja dan pemakaian obat klinik dalam satu alur yang terhubung.',
    },
];

const { isSubmitting } = useAuthStage();
const { isDark } = useTheme();

const stageRef = ref<HTMLElement | null>(null);
const activeIndex = ref<number>(0);
const cycleKey = ref<number>(0);
const pointerX = ref<number>(52);
const pointerY = ref<number>(48);

let cycleTimer: ReturnType<typeof setInterval> | null = null;
let rafId: number | null = null;
let reducedMotion = false;
let canTrackPointer = false;
let pendingClientX = 0;
let pendingClientY = 0;

const activePillar = computed<EditorialPillar>(
    () => EDITORIAL_PILLARS[activeIndex.value] ?? EDITORIAL_PILLARS[0]
);

const specularStyle = computed(() => ({
    background: isDark.value
        ? `radial-gradient(420px circle at ${pointerX.value}% ${pointerY.value}%, rgba(56, 189, 248, 0.075), transparent 72%)`
        : `radial-gradient(420px circle at ${pointerX.value}% ${pointerY.value}%, rgba(125, 211, 252, 0.085), transparent 72%)`,
}));

function restartCycle(): void {
    if (cycleTimer !== null) {
        clearInterval(cycleTimer);
        cycleTimer = null;
    }
    if (reducedMotion) {
        return;
    }
    cycleTimer = setInterval(() => {
        activeIndex.value = (activeIndex.value + 1) % EDITORIAL_PILLARS.length;
        cycleKey.value += 1;
    }, CYCLE_DURATION_MS);
}

function selectPillar(index: number): void {
    activeIndex.value = index;
    cycleKey.value += 1;
    restartCycle();
}

function handlePointerMove(event: MouseEvent): void {
    if (!canTrackPointer || reducedMotion || !stageRef.value) {
        return;
    }
    pendingClientX = event.clientX;
    pendingClientY = event.clientY;
    if (rafId !== null) {
        return;
    }
    rafId = window.requestAnimationFrame(() => {
        rafId = null;
        const el = stageRef.value;
        if (!el) {
            return;
        }
        const rect = el.getBoundingClientRect();
        if (rect.width === 0 || rect.height === 0) {
            return;
        }
        const relX = (pendingClientX - rect.left) / rect.width;
        const relY = (pendingClientY - rect.top) / rect.height;
        pointerX.value = Math.max(0, Math.min(100, relX * 100));
        pointerY.value = Math.max(0, Math.min(100, relY * 100));
    });
}

onMounted(() => {
    if (typeof window === 'undefined') {
        return;
    }
    reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    canTrackPointer = window.matchMedia('(pointer: fine)').matches;
    restartCycle();
});

onUnmounted(() => {
    if (cycleTimer !== null) {
        clearInterval(cycleTimer);
        cycleTimer = null;
    }
    if (rafId !== null) {
        window.cancelAnimationFrame(rafId);
        rafId = null;
    }
});
</script>

<template>
    <aside
        ref="stageRef"
        class="clinical-stage relative flex h-full w-full flex-col justify-between overflow-hidden px-10 py-9 text-white select-none xl:px-14 xl:py-11"
        @mousemove="handlePointerMove"
    >
        <!-- Architectural hairline grid -->
        <div class="clinical-stage-grid pointer-events-none absolute inset-0" aria-hidden="true" />

        <!-- Subtle pointer-tracked specular light -->
        <div
            class="pointer-events-none absolute inset-0 transition-opacity duration-500"
            :style="specularStyle"
            aria-hidden="true"
        />

        <!-- Corner registration crosshairs -->
        <div class="pointer-events-none absolute top-5 left-5 text-white/25" aria-hidden="true">
            <svg width="14" height="14" viewBox="0 0 14 14" fill="none">
                <path d="M7 0V14M0 7H14" stroke="currentColor" stroke-width="1" />
            </svg>
        </div>
        <div class="pointer-events-none absolute right-5 top-5 text-white/25" aria-hidden="true">
            <svg width="14" height="14" viewBox="0 0 14 14" fill="none">
                <path d="M7 0V14M0 7H14" stroke="currentColor" stroke-width="1" />
            </svg>
        </div>
        <div class="pointer-events-none absolute bottom-5 left-5 text-white/25" aria-hidden="true">
            <svg width="14" height="14" viewBox="0 0 14 14" fill="none">
                <path d="M7 0V14M0 7H14" stroke="currentColor" stroke-width="1" />
            </svg>
        </div>
        <div class="pointer-events-none absolute right-5 bottom-5 text-white/25" aria-hidden="true">
            <svg width="14" height="14" viewBox="0 0 14 14" fill="none">
                <path d="M7 0V14M0 7H14" stroke="currentColor" stroke-width="1" />
            </svg>
        </div>

        <!-- Top bar -->
        <header class="relative z-10 flex items-center gap-3.5">
            <ClinicLogo size="md" variant="on-dark" animated />
            <div class="overflow-hidden pb-0.5">
                <div class="auth-mask-line text-[15px] leading-tight font-bold tracking-tight text-white">
                    Clinic Inventory System
                </div>
                <div
                    class="auth-mask-line mt-0.5 text-xs tracking-wide"
                    :class="isDark ? 'text-slate-300/80' : 'text-sky-100/75'"
                    style="--mask-delay: 80ms"
                >
                    Klinik Pabrik
                </div>
            </div>
        </header>

        <!-- Clean editorial typography centerpiece -->
        <div class="relative z-10 my-auto max-w-[480px] py-10">
            <!-- Animated eyebrow -->
            <div class="mb-5 flex items-center gap-3">
                <span
                    class="block h-px transition-all duration-300"
                    :class="[
                        isSubmitting ? 'w-11' : 'w-7',
                        isDark ? 'bg-[#38bdf8]/75' : 'bg-sky-300/70',
                    ]"
                    aria-hidden="true"
                />
                <div class="overflow-hidden">
                    <Transition name="stage-label-swap" mode="out-in">
                        <span
                            :key="activePillar.id"
                            class="inline-block text-xs font-bold tracking-[0.16em]"
                            :class="isDark ? 'text-[#38bdf8]' : 'text-sky-200/85'"
                        >
                            {{ activePillar.step }} — {{ activePillar.eyebrow }}
                        </span>
                    </Transition>
                </div>
            </div>

            <!-- Hero display headline -->
            <h2 class="m-0 text-[34px] leading-[1.2] font-bold tracking-tight text-white xl:text-[42px]">
                <span class="-mb-[0.14em] block overflow-hidden pb-[0.14em]">
                    <span class="auth-mask-line block" style="--mask-delay: 40ms">
                        Kendali inventaris klinik
                    </span>
                </span>
                <span class="-mb-[0.14em] block overflow-hidden pb-[0.14em]">
                    <span
                        class="auth-mask-line block"
                        :class="isDark ? 'text-[#38bdf8]' : 'text-sky-200'"
                        style="--mask-delay: 110ms"
                    >
                        yang rapi dan terukur.
                    </span>
                </span>
            </h2>

            <!-- Animated supporting copy -->
            <div class="mt-5 max-w-[430px] min-h-[56px] overflow-hidden">
                <Transition name="stage-label-swap" mode="out-in">
                    <p
                        :key="activePillar.id"
                        class="m-0 text-[15px] leading-relaxed"
                        :class="isDark ? 'text-slate-300/80' : 'text-sky-100/80'"
                    >
                        {{ activePillar.description }}
                    </p>
                </Transition>
            </div>
        </div>

        <!-- Clean typographic footer navigation -->
        <footer class="relative z-10">
            <div class="grid max-w-[460px] grid-cols-3 gap-4 border-t border-white/12 pt-5">
                <button
                    v-for="(pillar, idx) in EDITORIAL_PILLARS"
                    :key="pillar.id"
                    type="button"
                    class="group cursor-pointer border-0 bg-transparent p-0 text-left focus:outline-none"
                    :aria-pressed="activeIndex === idx"
                    @click="selectPillar(idx)"
                >
                    <div class="h-[2px] w-full overflow-hidden rounded-full bg-white/15">
                        <div
                            v-if="activeIndex === idx"
                            :key="`progress-${cycleKey}`"
                            class="pillar-progress-bar h-full w-full origin-left rounded-full bg-sky-300"
                        />
                    </div>
                    <div class="mt-2.5 flex items-baseline gap-2">
                        <span
                            class="font-mono text-[11px] font-semibold tracking-wider transition-colors duration-300"
                            :class="
                                activeIndex === idx
                                    ? 'text-sky-300'
                                    : 'text-sky-100/40 group-hover:text-sky-100/70'
                            "
                        >
                            {{ pillar.step }}
                        </span>
                        <span
                            class="truncate text-xs font-semibold tracking-wide transition-colors duration-300"
                            :class="
                                activeIndex === idx
                                    ? 'text-white'
                                    : 'text-sky-100/55 group-hover:text-sky-100/85'
                            "
                        >
                            {{ pillar.pillarLabel }}
                        </span>
                    </div>
                </button>
            </div>
        </footer>
    </aside>
</template>

<style scoped>
.clinical-stage {
    background: var(--app-auth-stage-bg);
    border-right: 1px solid var(--app-auth-stage-border);
}

.clinical-stage-grid {
    background-image:
        linear-gradient(to right, var(--app-auth-stage-grid) 1px, transparent 1px),
        linear-gradient(to bottom, var(--app-auth-stage-grid) 1px, transparent 1px);
    background-size: 36px 36px;
    mask-image: radial-gradient(ellipse 88% 82% at 50% 48%, #000 35%, transparent 100%);
    -webkit-mask-image: radial-gradient(ellipse 88% 82% at 50% 48%, #000 35%, transparent 100%);
}

.pillar-progress-bar {
    animation: pillar-progress-fill 4500ms linear forwards;
}

@keyframes pillar-progress-fill {
    from {
        transform: scaleX(0);
    }
    to {
        transform: scaleX(1);
    }
}

.stage-label-swap-enter-active,
.stage-label-swap-leave-active {
    transition: opacity 220ms cubic-bezier(0.22, 1, 0.36, 1),
        transform 220ms cubic-bezier(0.22, 1, 0.36, 1);
}

.stage-label-swap-enter-from {
    opacity: 0;
    transform: translateY(6px);
}

.stage-label-swap-leave-to {
    opacity: 0;
    transform: translateY(-6px);
}

@media (prefers-reduced-motion: reduce) {
    .pillar-progress-bar {
        animation: none;
        transform: scaleX(1);
    }

    .stage-label-swap-enter-active,
    .stage-label-swap-leave-active {
        transition: none;
    }
}
</style>
