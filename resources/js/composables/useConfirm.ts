import { reactive } from 'vue';

export type ConfirmOptions = {
    title: string;
    message?: string;
    confirmText?: string;
    cancelText?: string;
    /** Red confirm button, for actions that remove or overwrite something. */
    danger?: boolean;
};

type State = Required<Omit<ConfirmOptions, 'message'>> & {
    message: string;
    open: boolean;
    resolve: ((value: boolean) => void) | null;
};

/** One shared dialog for the whole app; ConfirmDialog.vue renders it. */
export const confirmState = reactive<State>({
    open: false,
    title: '',
    message: '',
    confirmText: 'Confirm',
    cancelText: 'Cancel',
    danger: false,
    resolve: null,
});

export function settleConfirm(value: boolean): void {
    confirmState.resolve?.(value);
    confirmState.resolve = null;
    confirmState.open = false;
}

/** App-styled replacement for window.confirm(); resolves true when confirmed. */
export function confirm(options: ConfirmOptions): Promise<boolean> {
    settleConfirm(false);

    return new Promise((resolve) => {
        Object.assign(confirmState, {
            message: '',
            confirmText: 'Confirm',
            cancelText: 'Cancel',
            danger: false,
            ...options,
            open: true,
            resolve,
        });
    });
}
