import { Pipe, PipeTransform, inject } from '@angular/core';
import { LocaleService } from './locale.service';
import { TRANSLATIONS } from './translations';
import { GERMAN } from './translations.de';

@Pipe({ name: 'translate', pure: false })
export class TranslatePipe implements PipeTransform {
  private readonly locale = inject(LocaleService);
  transform(value: string | null | undefined): string {
    if (!value) return '';
    const pair = TRANSLATIONS[value];
    return this.locale.locale() === 'ar' ? pair?.[0] ?? value : this.locale.locale() === 'de' ? pair?.[1] ?? GERMAN[value] ?? value : value;
  }
}
