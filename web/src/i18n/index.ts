import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import ja from './ja';
import en from './en';

const stored = (() => {
  try {
    return localStorage.getItem('easydev.locale');
  } catch {
    return null;
  }
})();
const browser = navigator.language?.toLowerCase().startsWith('ja') ? 'ja' : 'en';

i18n.use(initReactI18next).init({
  resources: { ja: { translation: ja }, en: { translation: en } },
  lng: stored === 'ja' || stored === 'en' ? stored : browser,
  fallbackLng: 'en',
  interpolation: { escapeValue: false },
});

export function setLocale(locale: 'ja' | 'en') {
  i18n.changeLanguage(locale);
  document.documentElement.lang = locale;
  try {
    localStorage.setItem('easydev.locale', locale);
  } catch {
    /* ignore */
  }
}

export default i18n;
