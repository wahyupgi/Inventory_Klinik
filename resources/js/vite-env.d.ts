/// <reference types="vite/client" />

declare module '*.vue' {
    import type { DefineComponent } from 'vue';
    const component: DefineComponent<Record<string, unknown>, Record<string, unknown>, unknown>;
    export default component;
}

declare global {
    function route(): {
        current(name?: string, params?: Record<string, unknown>): string | boolean | undefined;
        has(name: string): boolean;
    };
    function route(
        name: string,
        params?: Record<string, unknown> | string | number,
        absolute?: boolean
    ): string;

    interface Window {
        route: typeof route;
    }
}

export {};
