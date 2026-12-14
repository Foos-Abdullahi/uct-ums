import {
    createContext,
    useContext,
    useEffect,
    useState,
    type ReactNode,
} from 'react';
import { useTranslation } from 'react-i18next';

export type Language = 'en' | 'ar';

interface LanguageContextType {
    language: Language;
    setLanguage: (lang: Language) => void;
}

const LanguageContext = createContext<LanguageContextType | undefined>(undefined);

export function LanguageProvider({ children }: { children: ReactNode }) {
    const { i18n } = useTranslation();
    const [language, setLanguageState] = useState<Language>('en');

    useEffect(() => {
        const saved = window.localStorage.getItem('uct-ums-lang');

        if (saved === 'en' || saved === 'ar') {
            setLanguageState(saved);
            void i18n.changeLanguage(saved);
        }
    }, [i18n]);

    const setLanguage = (lang: Language) => {
        setLanguageState(lang);
        void i18n.changeLanguage(lang);
        window.localStorage.setItem('uct-ums-lang', lang);
    };

    return (
        <LanguageContext.Provider value={{ language, setLanguage }}>
            {children}
        </LanguageContext.Provider>
    );
}

export function useLanguage() {
    const context = useContext(LanguageContext);
    if (context === undefined) {
        throw new Error('useLanguage must be used within a LanguageProvider');
    }
    return context;
}
