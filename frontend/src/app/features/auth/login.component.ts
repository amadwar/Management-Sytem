import { ChangeDetectionStrategy, Component, signal } from '@angular/core';
import {
  FormControl,
  FormGroup,
  ReactiveFormsModule,
  Validators,
} from '@angular/forms';
import { Router } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';
@Component({
  selector: 'app-login',
  imports: [ReactiveFormsModule],
  template: `<main class="login-page">
    <form class="card login-card" [formGroup]="form" (ngSubmit)="submit()">
      <h1>MDR Business Platform</h1>
      <p>Sign in to your company workspace.</p>
      <label
        >Workspace<input
          formControlName="workspace"
          placeholder="acme" /></label
      ><label>Email<input formControlName="email" type="email" /></label
      ><label
        >Password<input formControlName="password" type="password"
      /></label>
      @if (error()) {
        <div class="error">{{ error() }}</div>
      }
      <button class="primary" [disabled]="form.invalid || loading()">
        {{ loading() ? 'Signing in...' : 'Sign in' }}
      </button>
    </form>
  </main>`,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class LoginComponent {
  readonly loading = signal(false);
  readonly error = signal('');
  readonly form = new FormGroup({
    workspace: new FormControl('', {
      nonNullable: true,
      validators: [Validators.required],
    }),
    email: new FormControl('', {
      nonNullable: true,
      validators: [Validators.required, Validators.email],
    }),
    password: new FormControl('', {
      nonNullable: true,
      validators: [Validators.required],
    }),
  });
  constructor(
    private auth: AuthService,
    private router: Router,
  ) {}
  submit() {
    if (this.form.invalid) return;
    this.loading.set(true);
    this.error.set('');
    this.auth.login(this.form.getRawValue()).subscribe({
      next: () => this.router.navigateByUrl('/dashboard'),
      error: (e) => {
        this.loading.set(false);
        this.error.set(
          e.status === 0
            ? 'Cannot reach the server. Check the API address and allowed frontend origin.'
            : e.status === 429
              ? 'Too many attempts. Please wait a minute.'
              : 'Invalid workspace or credentials.',
        );
      },
    });
  }
}
