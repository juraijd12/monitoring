import { reactive } from 'vue';

export type ConfirmOptions = {
    title: string;
    message?: string;
    confirmText?: string;
    cancelText?: string;
    /** Red confirm button, for actions that remove or overwrite something. */
    danger?: boolean;
};

export type AskOptions = Omit<ConfirmOptions, 'danger'> & {
    label: string;
    placeholder?: string;
    value?: string;
    maxlength?: number;
};

type State = Required<Omit<ConfirmOptions, 'message'>> & {
    message: string;
    open: boolean;
    /** Set when the dialog asks for text (ask()); null for a plain confirm. */
    input: {
        label: string;
        placeholder: string;
        value: string;
        maxlength: number;
    } | null;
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
    input: null,
    resolve: null,
});

export function settleConfirm(value: boolean): void {
    confirmState.resolve?.(value);
    confirmState.resolve = null;
    confirmState.open = false;
}

function open(
    options: ConfirmOptions,
    input: State['input'] = null,
): Promise<boolean> {
    settleConfirm(false);

    return new Promise((resolve) => {
        Object.assign(confirmState, {
            message: '',
            confirmText: 'Confirm',
            cancelText: 'Cancel',
            danger: false,
            ...options,
            input,
            open: true,
            resolve,
        });
    });
}

/** App-styled replacement for window.confirm(); resolves true when confirmed. */
export function confirm(options: ConfirmOptions): Promise<boolean> {
    return open(options);
}

/** App-styled replacement for window.prompt(); resolves the trimmed text, or null if cancelled or empty. */
export async function ask(options: AskOptions): Promise<string | null> {
    const {
        label,
        placeholder = '',
        value = '',
        maxlength = 255,
        ...rest
    } = options;
    const confirmed = await open(rest, {
        label,
        placeholder,
        value,
        maxlength,
    });
    const text = confirmState.input?.value.trim() ?? '';

    return confirmed && text !== '' ? text : null;
}
