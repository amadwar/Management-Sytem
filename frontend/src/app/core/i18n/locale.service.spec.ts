import { TestBed } from '@angular/core/testing';
import { afterEach, describe, expect, it } from 'vitest';
import { LocaleService } from './locale.service';
import { TranslatePipe } from './translate.pipe';

describe('Language preferences', () => {
  afterEach(() => { localStorage.removeItem('locale');document.documentElement.dir='ltr'; });
  it('restores German, persists Arabic and recovers from an unsupported saved language', () => {
    const locale=TestBed.inject(LocaleService);
    localStorage.setItem('locale','de');locale.init();
    expect(locale.t('Save','حفظ')).toBe('Speichern');expect(document.documentElement.lang).toBe('de');
    locale.set('ar');expect(localStorage.getItem('locale')).toBe('ar');expect(document.documentElement.dir).toBe('rtl');
    localStorage.setItem('locale','invalid');locale.init();expect(locale.locale()).toBe('en');
  });
  it('updates legacy UI labels when the language changes and preserves unknown business values', () => {
    const locale=TestBed.inject(LocaleService);
    const pipe=TestBed.runInInjectionContext(()=>new TranslatePipe());
    locale.set('de');expect(pipe.transform('Create customer')).toBe('Kunden anlegen');
    locale.set('ar');expect(pipe.transform('Create customer')).toBe('إنشاء عميل');
    expect(pipe.transform('Acme 2026')).toBe('Acme 2026');
  });
});
