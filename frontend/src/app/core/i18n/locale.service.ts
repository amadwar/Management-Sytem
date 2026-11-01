import { Injectable, signal } from '@angular/core';
import { GERMAN } from './translations.de';
import { TRANSLATIONS } from './translations';
export type AppLocale = 'ar' | 'en' | 'de';
@Injectable({ providedIn: 'root' })
export class LocaleService {
  readonly locale = signal<AppLocale>('en');
  set(locale: AppLocale) {
    this.locale.set(locale);
    document.documentElement.lang = locale;
    document.documentElement.dir = locale === 'ar' ? 'rtl' : 'ltr';
    localStorage.setItem('locale', locale);
  }
  init() {
    const saved = localStorage.getItem('locale');
    this.set(saved === 'ar' || saved === 'de' ? saved : 'en');
  }
  t(en: string, ar: string, de?: string): string {
    return this.locale() === 'ar' ? ar : this.locale() === 'de' ? (de ?? TRANSLATIONS[en]?.[1] ?? GERMAN[en] ?? en) : en;
  }
}
