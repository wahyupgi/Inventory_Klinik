import {
    inject,
    onScopeDispose,
    provide,
    readonly,
    ref,
    type InjectionKey,
    type Ref,
} from 'vue';

export type AuthFocusField = 'idle' | 'username' | 'password';

export interface AuthStageContext {
    focusedField: Readonly<Ref<AuthFocusField>>;
    isSubmitting: Readonly<Ref<boolean>>;
    hasError: Readonly<Ref<boolean>>;
    errorPulseKey: Readonly<Ref<number>>;
    setFocus: (field: AuthFocusField) => void;
    setSubmitting: (submitting: boolean) => void;
    triggerError: () => void;
    clearError: () => void;
}

const AUTH_STAGE_KEY: InjectionKey<AuthStageContext> = Symbol('auth-stage');

const fallbackFocus = ref<AuthFocusField>('idle');
const fallbackSubmitting = ref<boolean>(false);
const fallbackError = ref<boolean>(false);
const fallbackErrorPulse = ref<number>(0);

const fallbackContext: AuthStageContext = {
    focusedField: readonly(fallbackFocus),
    isSubmitting: readonly(fallbackSubmitting),
    hasError: readonly(fallbackError),
    errorPulseKey: readonly(fallbackErrorPulse),
    setFocus: () => {},
    setSubmitting: () => {},
    triggerError: () => {},
    clearError: () => {},
};

export function provideAuthStage(): AuthStageContext {
    const focusedField = ref<AuthFocusField>('idle');
    const isSubmitting = ref<boolean>(false);
    const hasError = ref<boolean>(false);
    const errorPulseKey = ref<number>(0);

    let errorResetTimer: ReturnType<typeof setTimeout> | null = null;

    function clearErrorResetTimer(): void {
        if (errorResetTimer !== null) {
            clearTimeout(errorResetTimer);
            errorResetTimer = null;
        }
    }

    function setFocus(field: AuthFocusField): void {
        focusedField.value = field;
    }

    function setSubmitting(submitting: boolean): void {
        isSubmitting.value = submitting;
    }

    function clearError(): void {
        clearErrorResetTimer();
        hasError.value = false;
    }

    function triggerError(): void {
        clearErrorResetTimer();
        hasError.value = true;
        errorPulseKey.value += 1;
        errorResetTimer = setTimeout(() => {
            hasError.value = false;
            errorResetTimer = null;
        }, 4000);
    }

    onScopeDispose(() => {
        clearErrorResetTimer();
    });

    const context: AuthStageContext = {
        focusedField: readonly(focusedField),
        isSubmitting: readonly(isSubmitting),
        hasError: readonly(hasError),
        errorPulseKey: readonly(errorPulseKey),
        setFocus,
        setSubmitting,
        triggerError,
        clearError,
    };

    provide(AUTH_STAGE_KEY, context);

    return context;
}

export function useAuthStage(): AuthStageContext {
    return inject(AUTH_STAGE_KEY, fallbackContext);
}
