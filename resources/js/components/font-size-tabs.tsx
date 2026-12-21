import type { HTMLAttributes } from 'react';
import { useTranslation } from 'react-i18next';
import type { FontSize } from '@/hooks/use-font-size';
import { FONT_SIZES, useFontSize } from '@/hooks/use-font-size';
import { cn } from '@/lib/utils';

const PREVIEW_CLASSES: Record<FontSize, string> = {
    small: 'text-xs',
    medium: 'text-base',
    large: 'text-xl',
};

export default function FontSizeTabs({
    className = '',
    ...props
}: HTMLAttributes<HTMLDivElement>) {
    const { t } = useTranslation();
    const { fontSize, updateFontSize } = useFontSize();

    return (
        <div
            className={cn(
                'inline-flex gap-1 rounded-lg bg-neutral-100 p-1 dark:bg-neutral-800',
                className,
            )}
            {...props}
        >
            {FONT_SIZES.map((size) => (
                <button
                    key={size}
                    type="button"
                    onClick={() => updateFontSize(size)}
                    className={cn(
                        'flex items-center gap-2 rounded-md px-3.5 py-1.5 transition-colors',
                        fontSize === size
                            ? 'bg-white shadow-xs dark:bg-neutral-700 dark:text-neutral-100'
                            : 'text-neutral-500 hover:bg-neutral-200/60 hover:text-black dark:text-neutral-400 dark:hover:bg-neutral-700/60',
                    )}
                >
                    <span className={cn('font-semibold', PREVIEW_CLASSES[size])}>
                        Aa
                    </span>
                    <span className="text-sm">{t(`font_size_${size}`)}</span>
                </button>
            ))}
        </div>
    );
}
