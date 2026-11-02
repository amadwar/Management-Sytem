import { Component, inject } from "@angular/core";
import {
  RouterLink,
  RouterLinkActive,
  RouterOutlet,
  Router,
} from "@angular/router";
import { PlatformAuthService } from "../../core/auth/platform-auth.service";
import { LanguageSwitcherComponent } from "../../core/i18n/language-switcher.component";
import { PlatformUi } from "./platform-ui.service";

@Component({
  selector: "app-platform-shell",
  imports: [
    RouterLink,
    RouterLinkActive,
    RouterOutlet,
    LanguageSwitcherComponent,
  ],
  template: ` <div class="platform-admin">
    <aside class="pa-sidebar">
      <a class="pa-brand" routerLink="/platform/overview"
        ><span class="pa-logo">m.</span
        ><span>MDR<span class="pa-brand-sub">BUSINESS PLATFORM</span></span></a
      >
      <span class="pa-nav-label">{{
        ui.t("VERWALTUNG", "MANAGEMENT", "الإدارة")
      }}</span>
      <nav aria-label="Platform">
        <a routerLink="/platform/overview" routerLinkActive="selected"
          ><span>◫</span>{{ ui.t("Übersicht", "Overview", "نظرة عامة") }}</a
        ><a routerLink="/platform/tenants" routerLinkActive="selected"
          ><span>▦</span>{{ ui.t("Unternehmen", "Companies", "الشركات") }}</a
        ><a routerLink="/platform/plans" routerLinkActive="selected"
          ><span>◇</span
          >{{
            ui.t("Tarife & Testphasen", "Plans & trials", "الخطط والتجارب")
          }}</a
        ><a routerLink="/platform/activity" routerLinkActive="selected"
          ><span>◷</span
          >{{ ui.t("Aktivitätsprotokoll", "Activity log", "سجل النشاط") }}</a
        >
      </nav>
      <div class="pa-sidebar-note">
        <span class="pa-live-dot"></span
        >{{
          ui.t("Lokale Verwaltung", "Local administration", "الإدارة المحلية")
        }}
        <p>
          {{
            ui.t(
              "Ein Ort für alle Unternehmen.",
              "One place for every company.",
              "مكان واحد لجميع الشركات."
            )
          }}
        </p>
      </div>
    </aside>
    <div class="pa-workspace">
      <header class="pa-topbar">
        <div>
          <span class="pa-breadcrumb">MDR / </span
          >{{
            ui.t(
              "Plattformverwaltung",
              "Platform administration",
              "إدارة المنصة"
            )
          }}
        </div>
        <div class="pa-top-actions">
          <app-language-switcher /><span class="pa-avatar">M</span
          ><span class="pa-admin-name">{{ auth.user()?.name }}</span
          ><button class="pa-link" (click)="logout()">
            {{ ui.t("Abmelden", "Sign out", "خروج") }}
          </button>
        </div>
      </header>
      <main class="pa-main"><router-outlet /></main>
      <footer class="pa-footer">
        MDR Business Platform
        <span>{{
          ui.t(
            "Zugänge mit Verantwortung verwalten.",
            "Manage access with confidence.",
            "إدارة الوصول بثقة."
          )
        }}</span>
      </footer>
    </div>
  </div>`,
})
export class PlatformShellComponent {
  readonly ui = inject(PlatformUi);
  readonly auth = inject(PlatformAuthService);
  private router = inject(Router);
  constructor() {
    this.auth.loadMe().subscribe({
      error: () => {
        localStorage.removeItem("mdr_platform_token");
        void this.router.navigateByUrl("/platform/login");
      },
    });
  }
  logout() {
    this.auth.logout().subscribe({
      error: () => {
        localStorage.removeItem("mdr_platform_token");
        void this.router.navigateByUrl("/platform/login");
      },
    });
  }
}
