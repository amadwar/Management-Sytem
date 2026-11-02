import { Component, inject, signal } from "@angular/core";
import { Router } from "@angular/router";
import { ApiService } from "../../core/api/api.service";
import { AuthService } from "../../core/auth/auth.service";
import { PlatformUi, Access } from "../platform/platform-ui.service";
import { LanguageSwitcherComponent } from "../../core/i18n/language-switcher.component";
@Component({
  selector: "app-access-unavailable",
  imports: [LanguageSwitcherComponent],
  template: `<main class="login-page">
    <section class="card login-card">
      <app-language-switcher />
      <h1>
        {{
          ui.t(
            "Zugang derzeit nicht verfügbar",
            "Access currently unavailable",
            "الوصول غير متاح حالياً"
          )
        }}
      </h1>
      <p>
        {{
          ui.t(
            "Bitte wende dich an deinen Plattformbetreiber, um deinen Zugang oder dein Abonnement zu klären. Deine Daten bleiben erhalten.",
            "Contact your platform operator about your access or subscription. Your data is retained.",
            "تواصل مع مشغّل المنصة بخصوص الوصول أو الاشتراك. تبقى بياناتك محفوظة."
          )
        }}
      </p>
      @if (access(); as a) {
        <p>{{ ui.state(a.state) }} · {{ a.plan_name || "—" }}</p>
        @if (a.ends_at) {
          <p>{{ ui.t("Ende", "End", "النهاية") }}: {{ ui.date(a.ends_at) }}</p>
        }
      }
      @if (error()) {
        <div class="error" role="alert">{{ error() }}</div>
      }
      <button class="primary" (click)="check()" [disabled]="busy()">
        {{
          ui.t("Zugang erneut prüfen", "Check access again", "التحقق مجدداً")
        }}</button
      ><button (click)="logout()">
        {{ ui.t("Abmelden", "Sign out", "خروج") }}
      </button>
    </section>
  </main>`,
})
export class AccessUnavailableComponent {
  readonly ui = inject(PlatformUi);
  private api = inject(ApiService);
  private router = inject(Router);
  private auth = inject(AuthService);
  readonly access = signal<Access | null>(null);
  readonly busy = signal(false);
  readonly error = signal("");
  constructor() {
    this.check();
  }
  check() {
    if (this.busy()) return;
    this.busy.set(true);
    this.api.get<{ data: Access }>("/auth/access").subscribe({
      next: (r) => {
        this.busy.set(false);
        this.access.set(r.data);
        if (r.data.allowed) void this.router.navigateByUrl("/dashboard");
      },
      error: (e) => {
        this.busy.set(false);
        this.error.set(this.ui.error(e));
      },
    });
  }
  logout() {
    this.auth.logout().subscribe({
      error: () => {
        localStorage.removeItem("mdr_token");
        void this.router.navigateByUrl("/login");
      },
    });
  }
}
