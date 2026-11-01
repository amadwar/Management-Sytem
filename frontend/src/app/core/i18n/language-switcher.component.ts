import { Component, inject } from '@angular/core';
import { LocaleService } from './locale.service';

@Component({
  selector: 'app-language-switcher',
  template: `<label>{{ locale.t('Language', 'اللغة', 'Sprache') }}
    <select [value]="locale.locale()" (change)="change($event)" aria-label="Language / اللغة / Sprache">
      <option value="ar">العربية</option><option value="en">English</option><option value="de">Deutsch</option>
    </select></label>`,
})
export class LanguageSwitcherComponent {
  readonly locale = inject(LocaleService);
  change(event: Event) {
    const value = (event.target as HTMLSelectElement).value;
    if (value === 'ar' || value === 'en' || value === 'de') this.locale.set(value);
  }
}
