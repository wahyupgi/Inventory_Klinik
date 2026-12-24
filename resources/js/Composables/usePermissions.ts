import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import type { SharedPageProps } from '@/Types';

export function usePermissions() {
    const page = usePage<SharedPageProps>();

    const permissions = computed<string[]>(() => page.props.auth?.permissions ?? []);
    const roles = computed<string[]>(() => page.props.auth?.roles ?? []);

    function can(permission: string): boolean {
        return permissions.value.includes(permission);
    }

    function canAny(list: string[]): boolean {
        return list.some((permission) => permissions.value.includes(permission));
    }

    return {
        permissions,
        roles,
        can,
        canAny,
    };
}
