import {
  ChangeDetectionStrategy,
  Component,
  OnInit,
  signal,
} from "@angular/core";
import { RouterLink, RouterOutlet } from "@angular/router";
import { ApiService } from "../core/api/api.service";
import { AuthService } from "../core/auth/auth.service";
import { LocaleService } from "../core/i18n/locale.service";

@Component({
  selector: "app-shell",
  imports: [RouterLink, RouterOutlet],
  template: `
    <div class="app-shell">
      <aside class="sidebar">
        <div class="brand">MDR Business</div>

        <nav>
          <a routerLink="/setup">{{
            locale.t("Getting started", "إعداد الشركة", "Erste Schritte")
          }}</a>
          <a routerLink="/dashboard">
            {{ locale.t("Dashboard", "لوحة البداية") }}
          </a>

          <a routerLink="/organization">
            {{ locale.t("Organization", "الشركة") }}
          </a>

          <a routerLink="/branches">
            {{ locale.t("Branches", "الفروع") }}
          </a>

          <a routerLink="/users">
            {{ locale.t("Users", "المستخدمون") }}
          </a>

          <a routerLink="/roles">
            {{ locale.t("Roles", "الأدوار") }}
          </a>

          <a routerLink="/modules">
            {{ locale.t("Modules", "الوحدات") }}
          </a>

          <a routerLink="/settings">
            {{ locale.t("Settings", "الإعدادات") }}
          </a>

          <a routerLink="/audit">
            {{ locale.t("Audit Log", "سجل العمليات") }}
          </a>

          <div class="nav-section">
            {{ locale.t("Catalog", "الكتالوج") }}
          </div>

          <a routerLink="/catalog">
            {{ locale.t("Products & Services", "المنتجات والخدمات") }}
          </a>

          @if (moduleAvailable("crm")) {
            <div class="nav-section">CRM</div>

            <a routerLink="/crm/customers">
              {{ locale.t("Customers", "العملاء") }}
            </a>

            <a routerLink="/crm/leads">
              {{ locale.t("Leads", "العملاء المحتملون") }}
            </a>
            <a routerLink="/crm/opportunities">{{
              locale.t("Opportunities", "الفرص التجارية")
            }}</a
            ><a routerLink="/crm/tickets">{{
              locale.t("Tickets & complaints", "التذاكر والشكاوى")
            }}</a
            ><a routerLink="/crm/reports">{{
              locale.t("Reports & data", "التقارير والاستيراد")
            }}</a>
          }
          <div class="nav-section">
            {{ locale.t("Sales", "المبيعات") }}
          </div>
          @if (moduleAvailable("sales")) {
            <a routerLink="/sales">{{
              locale.t("Sales & invoices", "المبيعات والفواتير")
            }}</a>
          }
          <div class="nav-section">
            {{ locale.t("Operations", "العمليات") }}
          </div>
          @if (moduleAvailable("finance")) {
            <a routerLink="/finance">{{
              locale.t("Finance", "المالية", "Finanzen")
            }}</a>
          }
          @if (moduleAvailable("inventory")) {
            <a routerLink="/inventory">{{
              locale.t("Inventory & purchasing", "المخزون والمشتريات")
            }}</a>
          }
        </nav>

        <div class="sidebar-actions">
          <label for="app-language">{{
            locale.t("Language", "اللغة", "Sprache")
          }}</label>
          <select
            id="app-language"
            [value]="locale.locale()"
            (change)="changeLanguage($event)"
          >
            <option value="ar">العربية</option>
            <option value="en">English</option>
            <option value="de">Deutsch</option>
          </select>

          <button (click)="auth.logout().subscribe()">
            {{ locale.t("Logout", "تسجيل الخروج") }}
          </button>
        </div>
      </aside>

      <main>
        <header class="topbar">
          <strong>
            {{ auth.user()?.name || "Account" }}
          </strong>
        </header>

        <section class="content">
          <router-outlet />
        </section>
      </main>
    </div>
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ShellComponent implements OnInit {
  readonly accessModules = signal<Record<string, boolean> | null>(null);
  moduleAvailable(code: string) {
    return this.accessModules()?.[code] ?? true;
  }
  changeLanguage(event: Event) {
    const value = (event.target as HTMLSelectElement).value;
    if (value === "ar" || value === "en" || value === "de")
      this.locale.set(value);
  }
  constructor(
    private api: ApiService,
    public auth: AuthService,
    public locale: LocaleService,
  ) {}

  ngOnInit(): void {
    this.locale.init();
    this.auth.loadMe().subscribe();
    this.api
      .get<{ data: { modules: Record<string, boolean> } }>("/auth/access")
      .subscribe({
        next: (r) => this.accessModules.set(r.data.modules),
        error: () => {},
      });
  }
}
