import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { RouterOutlet } from '@angular/router';
import { LocaleService } from './core/i18n/locale.service';
@Component({selector:'app-root',imports:[RouterOutlet],template:'<router-outlet />',changeDetection:ChangeDetectionStrategy.OnPush})
export class AppComponent { constructor() { inject(LocaleService).init(); } }
