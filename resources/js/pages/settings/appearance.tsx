import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppearanceTabs from '@/components/appearance-tabs';
import FontSizeTabs from '@/components/font-size-tabs';
import Heading from '@/components/heading';
import { edit as editAppearance } from '@/routes/appearance';

export default function Appearance() {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('appearance_settings')} />

            <h1 className="sr-only">{t('appearance_settings')}</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('appearance_settings')}
                    description={t('appearance_settings_description')}
                />
                <AppearanceTabs />

                <Heading
                    variant="small"
                    title={t('font_size')}
                    description={t('font_size_description')}
                />
                <FontSizeTabs />
            </div>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'Appearance',
            href: editAppearance(),
        },
    ],
};
