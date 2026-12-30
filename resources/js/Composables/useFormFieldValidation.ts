import { watch, type Ref } from 'vue';

export const ITEM_TYPE_VALUES = ['medicine', 'bmhp', 'equipment', 'clinic_supply'] as const;

export const STORAGE_ZONE_VALUES = [
    'medicine',
    'bmhp',
    'equipment',
    'clinic_supply',
    'cold_chain',
    'quarantine',
    'general',
] as const;

const CODE_REGEX = /^[A-Z0-9][A-Z0-9_-]*$/;
const USERNAME_REGEX = /^[a-z0-9._-]+$/;
const DATE_REGEX = /^(\d{4})-(\d{2})-(\d{2})$/;

/**
 * Show the red required asterisk while the field is empty, invalid, or has an active error.
 * Once the user fills in a valid value (and no error remains), the mark hides automatically.
 */
export function needsRequiredMark(isValid: boolean, error?: string | null): boolean {
    return !isValid || Boolean(error);
}

export function isValidText(
    value: unknown,
    options: { min?: number; max?: number; trim?: boolean } = {}
): boolean {
    if (typeof value !== 'string') {
        return false;
    }

    const normalized = options.trim === false ? value : value.trim();
    const min = options.min ?? 1;

    if (normalized.length < min) {
        return false;
    }

    if (options.max !== undefined && normalized.length > options.max) {
        return false;
    }

    return true;
}

export function isValidCode(value: unknown, max = 50): boolean {
    if (typeof value !== 'string') {
        return false;
    }

    const normalized = value.trim().toUpperCase();
    return normalized.length >= 1 && normalized.length <= max && CODE_REGEX.test(normalized);
}

export function isValidUsername(value: unknown): boolean {
    if (typeof value !== 'string') {
        return false;
    }

    const normalized = value.trim().toLowerCase();
    return normalized.length >= 3 && normalized.length <= 60 && USERNAME_REGEX.test(normalized);
}

export function isValidNumber(
    value: unknown,
    options: { min?: number; max?: number; integer?: boolean; gt?: number } = {}
): boolean {
    if (value === null || value === undefined || value === '') {
        return false;
    }

    if (typeof value === 'string' && value.trim() === '') {
        return false;
    }

    const num = Number(value);
    if (!Number.isFinite(num)) {
        return false;
    }

    if (options.integer && !Number.isInteger(num)) {
        return false;
    }

    if (options.min !== undefined && num < options.min) {
        return false;
    }

    if (options.gt !== undefined && num <= options.gt) {
        return false;
    }

    if (options.max !== undefined && num > options.max) {
        return false;
    }

    return true;
}

export function isPositiveId(value: unknown): boolean {
    return isValidNumber(value, { integer: true, min: 1 });
}

export function isValidDateString(value: unknown): boolean {
    if (typeof value !== 'string') {
        return false;
    }

    const match = DATE_REGEX.exec(value.trim());
    if (!match) {
        return false;
    }

    const year = Number(match[1]);
    const month = Number(match[2]);
    const day = Number(match[3]);
    const parsed = new Date(Date.UTC(year, month - 1, day));

    return (
        parsed.getUTCFullYear() === year &&
        parsed.getUTCMonth() === month - 1 &&
        parsed.getUTCDate() === day
    );
}

export function isValidOption<T extends string>(value: unknown, allowed: readonly T[]): boolean {
    return typeof value === 'string' && (allowed as readonly string[]).includes(value);
}

export function clearErrorKey(errors: Ref<Record<string, string>>, key: string): void {
    if (!errors.value[key]) {
        return;
    }

    const next = { ...errors.value };
    delete next[key];
    errors.value = next;
}

/**
 * Automatically clear a field's error entry when its reactive value changes.
 */
export function useAutoClearErrors(
    errors: Ref<Record<string, string>>,
    sources: Record<string, () => unknown>
): void {
    for (const [key, getter] of Object.entries(sources)) {
        watch(getter, (next, prev) => {
            if (next !== prev) {
                clearErrorKey(errors, key);
            }
        });
    }
}

/**
 * Automatically clear dynamic line-item errors (`items.<index>.<field>`) when a line field changes,
 * or reset line errors when rows are added/removed so errors never shift to the wrong row.
 */
export function useAutoClearLineErrors<T extends object>(
    errors: Ref<Record<string, string>>,
    itemsGetter: () => T[],
    prefix = 'items'
): void {
    watch(
        () => itemsGetter().map((item) => ({ ...item }) as Record<string, unknown>),
        (nextList, prevList) => {
            const keys = Object.keys(errors.value);
            if (keys.length === 0) {
                return;
            }

            const updated = { ...errors.value };
            let changed = false;

            if (!prevList || nextList.length !== prevList.length) {
                for (const key of keys) {
                    if (key === prefix || key.startsWith(`${prefix}.`)) {
                        delete updated[key];
                        changed = true;
                    }
                }
            } else {
                nextList.forEach((nextItem, index) => {
                    const prevItem = prevList[index];
                    if (!prevItem) {
                        return;
                    }
                    for (const field of Object.keys(nextItem)) {
                        if (nextItem[field] !== prevItem[field]) {
                            const errKey = `${prefix}.${index}.${field}`;
                            if (updated[errKey]) {
                                delete updated[errKey];
                                changed = true;
                            }
                        }
                    }
                });
            }

            if (changed) {
                errors.value = updated;
            }
        }
    );
}

interface InertiaFormLike<T extends Record<string, unknown>> {
    errors: Partial<Record<keyof T, string>>;
    clearErrors: (...fields: Array<keyof T>) => void;
    data: () => T;
}

/**
 * Automatically clear Inertia `useForm` errors when the corresponding field value changes.
 */
export function useAutoClearFormErrors<T extends Record<string, unknown>>(
    form: InertiaFormLike<T>,
    fields?: Array<keyof T & string>
): void {
    const keys = fields ?? (Object.keys(form.data()) as Array<keyof T & string>);
    for (const key of keys) {
        watch(
            () => (form as unknown as Record<string, unknown>)[key],
            (next, prev) => {
                if (next !== prev && form.errors[key]) {
                    form.clearErrors(key);
                }
            }
        );
    }
}
