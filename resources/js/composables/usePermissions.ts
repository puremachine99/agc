import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Permission checks for hiding UI. The server re-checks every request, so
 * these only decide what is shown; they are never a security boundary.
 * Permission keys come from App\Services\Authorization\PermissionCatalog.
 */
export function usePermissions() {
    const page = usePage();

    const permissions = computed(
        () => new Set(page.props.auth.permissions ?? []),
    );
    const isSuperAdmin = computed(() => page.props.auth.isSuperAdmin ?? false);
    const profiles = computed(
        () => page.props.auth.profiles ?? { sales: false, teknisi: false },
    );

    function can(permission: string): boolean {
        return isSuperAdmin.value || permissions.value.has(permission);
    }

    function canAny(...list: string[]): boolean {
        return list.some((permission) => can(permission));
    }

    return { can, canAny, isSuperAdmin, profiles };
}
