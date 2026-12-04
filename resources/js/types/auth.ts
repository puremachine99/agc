export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    roles: string[];
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    theme?: 'default' | 'tech' | 'lux' | 'professional';
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type PortalClient = {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    client: PortalClient | null;
    impersonating?: boolean;
    /** Effective permissions of the logged-in staff user. */
    permissions: string[];
    isSuperAdmin: boolean;
    /** Whether the user has a linked sales / teknisi profile. */
    profiles: { sales: boolean; teknisi: boolean };
};

export type NotificationItem = {
    id: string;
    title: string;
    message: string;
    url: string | null;
    read_at: string | null;
    created_at: string;
};

export type Notifications = {
    unreadCount: number;
    items: NotificationItem[];
} | null;

/* @chisel-passkeys */
export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};
/* @end-chisel-passkeys */

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
