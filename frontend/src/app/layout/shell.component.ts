import { ChangeDetectionStrategy, Component, OnInit } from '@angular/core';
import { RouterLink, RouterOutlet } from '@angular/router';
import { AuthService } from '../core/auth/auth.service';
import { LocaleService } from '../core/i18n/locale.service';

@Component({
  selector: 'app-shell',
  imports: [RouterLink, RouterOutlet],
  template: `
    <div class="app-shell">
      <aside class="sidebar">
        <div class="brand">MDR Business</div>

        <nav>
          <a routerLink="/dashboard">
            {{ locale.locale() === 'ar' ? 'لوحة البداية' : 'Dashboard' }}
          </a>

          <a routerLink="/organization">
            {{ locale.locale() === 'ar' ? 'الشركة' : 'Organization' }}
          </a>

          <a routerLink="/branches">
            {{ locale.locale() === 'ar' ? 'الفروع' : 'Branches' }}
          </a>

          <a routerLink="/users">
            {{ locale.locale() === 'ar' ? 'المستخدمون' : 'Users' }}
          </a>

          <a routerLink="/roles">
            {{ locale.locale() === 'ar' ? 'الأدوار' : 'Roles' }}
          </a>

          <a routerLink="/modules">
            {{ locale.locale() === 'ar' ? 'الوحدات' : 'Modules' }}
          </a>

          <a routerLink="/settings">
            {{ locale.locale() === 'ar' ? 'الإعدادات' : 'Settings' }}
          </a>

          <a routerLink="/audit">
            {{ locale.locale() === 'ar' ? 'سجل العمليات' : 'Audit Log' }}
          </a>

          <div class="nav-section">
            {{ locale.locale() === 'ar' ? 'الكتالوج' : 'Catalog' }}
          </div>

          <a routerLink="/catalog">
            {{
              locale.locale() === 'ar'
                ? 'المنتجات والخدمات'
                : 'Products & Services'
            }}
          </a>

          <div class="nav-section">CRM</div>

          <a routerLink="/crm/customers">
            {{ locale.locale() === 'ar' ? 'العملاء' : 'Customers' }}
          </a>

          <a routerLink="/crm/leads">
            {{ locale.locale() === 'ar' ? 'العملاء المحتملون' : 'Leads' }}
          </a>
          <a routerLink="/crm/opportunities">{{
            locale.locale() === 'ar' ? 'الفرص التجارية' : 'Opportunities'
          }}</a
          ><a routerLink="/crm/tickets">{{
            locale.locale() === 'ar'
              ? 'التذاكر والشكاوى'
              : 'Tickets & complaints'
          }}</a
          ><a routerLink="/crm/reports">{{
            locale.locale() === 'ar' ? 'التقارير والاستيراد' : 'Reports & data'
          }}</a>
          <div class="nav-section">
            {{ locale.locale() === 'ar' ? 'المبيعات' : 'Sales' }}
          </div>
          <a routerLink="/sales">{{
            locale.locale() === 'ar' ? 'المبيعات والفواتير' : 'Sales & invoices'
          }}</a>
          <div class="nav-section">{{ locale.locale() === 'ar' ? 'العمليات' : 'Operations' }}</div>
          <a routerLink="/inventory">{{ locale.locale() === 'ar' ? 'المخزون والمشتريات' : 'Inventory & purchasing' }}</a>
        </nav>

        <div class="sidebar-actions">
          <button (click)="locale.set(locale.locale() === 'ar' ? 'en' : 'ar')">
            AR / EN
          </button>

          <button (click)="auth.logout().subscribe()">
            {{ locale.locale() === 'ar' ? 'تسجيل الخروج' : 'Logout' }}
          </button>
        </div>
      </aside>

      <main>
        <header class="topbar">
          <strong>
            {{ auth.user()?.name || 'Account' }}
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
  constructor(
    public auth: AuthService,
    public locale: LocaleService,
  ) {}

  ngOnInit(): void {
    this.locale.init();
    this.auth.loadMe().subscribe();
  }
}
