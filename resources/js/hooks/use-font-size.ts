import { useSyncExternalStore } from 'react';

export type FontSize = 'small' | 'medium' | 'large';

export const FONT_SIZES: readonly FontSize[] = ['small', 'medium', 'large'];

const STORAGE_KEY = 'font_size';
const DEFAULT_FONT_SIZE: FontSize = 'medium';

const listeners = new Set<() => void>();
let currentFontSize: FontSize = DEFAULT_FONT_SIZE;

const isFontSize = (value: string | null): value is FontSize =>
    FONT_SIZES.includes(value as FontSize);

const applyFontSize = (fontSize: FontSize): void => {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.dataset.fontSize = fontSize;
};

export function initializeFontSize(): void {
    if (typeof window === 'undefined') {
        return;
    }

    const stored = localStorage.getItem(STORAGE_KEY);

    currentFontSize = isFontSize(stored) ? stored : DEFAULT_FONT_SIZE;
    applyFontSize(currentFontSize);
}

const subscribe = (callback: () => void) => {
    listeners.add(callback);

    return () => listeners.delete(callback);
};

export function useFontSize() {
    const fontSize: FontSize = useSyncExternalStore(
        subscribe,
        () => currentFontSize,
        () => DEFAULT_FONT_SIZE,
    );

    const updateFontSize = (size: FontSize): void => {
        currentFontSize = size;
        localStorage.setItem(STORAGE_KEY, size);
        applyFontSize(size);
        listeners.forEach((listener) => listener());
    };

    return { fontSize, updateFontSize } as const;
}
