import { TranslatePipe } from "../../core/i18n/translate.pipe";
import { LanguageSwitcherComponent } from "../../core/i18n/language-switcher.component";
import { ChangeDetectionStrategy, Component, signal } from "@angular/core";
import { HttpErrorResponse } from "@angular/common/http";
import {
  FormControl,
  FormGroup,
  ReactiveFormsModule,
  Validators,
} from "@angular/forms";
import { Router } from "@angular/router";
import { PlatformAuthService } from "../../core/auth/platform-auth.service";

@Component({
  selector: "app-platform-login",
  imports: [TranslatePipe, LanguageSwitcherComponent, ReactiveFormsModule],
  template: `
    <main class="login-page">
      <form class="card login-card" [formGroup]="form" (ngSubmit)="submit()">
        <h1>{{ "Platform Administration" | translate }}</h1>
        <app-language-switcher />
        <p>{{ "Super Admin access." | translate }}</p>
        <label
          >{{ "Email" | translate }}<input formControlName="email" type="email"
        /></label>
        <label
          >{{ "Password" | translate
          }}<input formControlName="password" type="password"
        /></label>
        @if (error()) {
          <div class="error">{{ error() | translate }}</div>
        }
        <button class="primary" [disabled]="form.invalid || loading()">
          {{
            loading() ? ("Signing in..." | translate) : ("Sign in" | translate)
          }}
        </button>
      </form>
    </main>
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class PlatformLoginComponent {
  readonly loading = signal(false);
  readonly error = signal("");

  readonly form = new FormGroup({
    email: new FormControl("", {
      nonNullable: true,
      validators: [Validators.required, Validators.email],
    }),
    password: new FormControl("", {
      nonNullable: true,
      validators: [Validators.required],
    }),
  });

  constructor(
    private readonly auth: PlatformAuthService,
    private readonly router: Router,
  ) {}

  submit(): void {
    if (this.form.invalid || this.loading()) return;

    this.loading.set(true);
    this.error.set("");

    this.auth.login(this.form.getRawValue()).subscribe({
      next: () => void this.router.navigateByUrl("/platform/overview"),
      error: (error: HttpErrorResponse) => {
        this.loading.set(false);
        this.error.set(
          error.status === 0
            ? "Cannot reach the API. Make sure Laravel is running on 127.0.0.1:8001."
            : "Invalid credentials.",
        );
      },
    });
  }
}
