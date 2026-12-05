export type UserRole = 'admin' | 'editor';

export type User = {
    id: number;
    name: string;
    username: string | null;
    email: string | null;
    role: UserRole;
    is_active: boolean;
    avatar?: string;
    last_login_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    can: {
        manageSystem: boolean;
    };
};

export type LocationOption = {
    id: number;
    name: string;
    is_active: boolean;
};

export type RoleOption = {
    value: UserRole;
    label: string;
};
