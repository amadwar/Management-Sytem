import { TranslatePipe } from '../../core/i18n/translate.pipe';
import {
  ChangeDetectionStrategy,
  Component,
  OnInit,
  signal,
} from '@angular/core';
import { ApiService } from '../../core/api/api.service';

interface ModuleRow {
  code: string;
  name: string;
  description?: string;
  is_core: boolean;
  enabled: boolean;
  allowed?: boolean;
}

@Component({
  selector: 'app-modules', imports: [TranslatePipe],
  template: `
    <h1>{{ "Modules" | translate }}</h1>
    <p>{{ "Enable business capabilities per tenant." | translate }}</p>

    @if (errorMessage()) {
      <div class="alert alert-error">
        {{ errorMessage() }}
      </div>
    }

    @if (successMessage()) {
      <div class="alert alert-success">
        {{ successMessage() }}
      </div>
    }

    <div class="grid">
      @for (module of modules(); track module.code) {
        <article class="card">
          <div class="module-title">
            <h3>{{ module.name  | translate }}</h3>

            <span class="badge">
              {{ module.enabled ? ('Enabled' | translate) : ('Disabled' | translate) }}
            </span>
          </div>

          <p>{{ module.description | translate }}</p>

          <small>
            {{ module.is_core ? ('Core module' | translate) : ('Optional module' | translate) }}
          </small>

          <div style="margin-top: 1rem;">
            @if(module.allowed===false){<p>{{'Contact the platform operator to enable this module.'|translate}}</p>}
            @if (module.is_core) {
              <button
                type="button"
                disabled
              >
                {{ "Core module" | translate }}</button>
            } @else {
              <button
                type="button"
                class="primary"
                [disabled]="loadingCode() === module.code || module.allowed===false"
                (click)="toggleModule(module)"
              >
                @if (loadingCode() === module.code) {
                  {{ "Saving..." | translate }}} @else {
                  {{ module.enabled ? ('Disable' | translate) : ('Enable' | translate) }}
                }
              </button>
            }
          </div>
        </article>
      }
    </div>
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ModulesComponent implements OnInit {
  readonly modules = signal<ModuleRow[]>([]);
  readonly loadingCode = signal<string | null>(null);
  readonly errorMessage = signal('');
  readonly successMessage = signal('');

  constructor(private api: ApiService) {}

  ngOnInit(): void {
    this.loadModules();
  }

  loadModules(): void {
    this.errorMessage.set('');

    this.api
      .get<{ data: ModuleRow[] }>('/modules')
      .subscribe({
        next: (response) => {
          this.modules.set(response.data);
        },
        error: (error) => {
          this.errorMessage.set(
            error?.error?.message ??
              'Could not load modules.'
          );
        },
      });
  }

  toggleModule(module: ModuleRow): void {
    if (module.is_core) {
      return;
    }

    this.errorMessage.set('');
    this.successMessage.set('');
    this.loadingCode.set(module.code);

    this.api
      .put<{ data: { code: string; enabled: boolean } }>(
        `/modules/${module.code}/activation`,
        {
          enabled: !module.enabled,
        }
      )
      .subscribe({
        next: (response) => {
          this.modules.update((rows) =>
            rows.map((row) =>
              row.code === response.data.code
                ? {
                    ...row,
                    enabled: response.data.enabled,
                  }
                : row
            )
          );

          this.successMessage.set(
            `${module.name} ${
              response.data.enabled
                ? 'enabled'
                : 'disabled'
            } successfully.`
          );

          this.loadingCode.set(null);
        },
        error: (error) => {
          this.errorMessage.set(
            error?.error?.message ??
              `Could not update ${module.name}.`
          );

          this.loadingCode.set(null);
        },
      });
  }
}
