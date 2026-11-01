import { ChangeDetectionStrategy, Component } from '@angular/core';
import { RouterLink } from '@angular/router';
import { LocaleService } from '../../core/i18n/locale.service';
@Component({
  selector: 'app-dashboard',
  imports: [RouterLink],
  template: `
    <div class="page-head">
      <div>
        <p class="eyebrow">MDR BUSINESS</p>
        <h1>{{ t('Your business workspace', 'مساحة إدارة أعمالك') }}</h1>
        <p>
          {{
            t(
              'Manage relationships, follow up on opportunities and turn orders into paid invoices.',
              'أدر علاقات العملاء، تابع الفرص، وحوّل الطلبات إلى فواتير محصّلة.'
            )
          }}
        </p>
      </div>
    </div>
    <div class="grid">
      <article class="card"><h2>{{ locale.t('Start here', 'ابدأ من هنا', 'Hier starten') }}</h2><p>{{ locale.t('Company details and a guided first sale.', 'بيانات الشركة وخطوات أول عملية بيع.', 'Unternehmensdaten und Anleitung zum ersten Verkauf.') }}</p><a routerLink="/setup">{{ locale.t('Prepare company →', 'تجهيز الشركة ←', 'Unternehmen einrichten →') }}</a></article>
      <article class="card">
        <h2>{{ locale.t('Finance', 'المالية', 'Finanzen') }}</h2>
        <p>{{ locale.t('Accounts, expenses, collections and financial reports.', 'الحسابات والمصروفات والتحصيلات والتقارير المالية.', 'Konten, Ausgaben, Zahlungseingänge und Finanzberichte.') }}</p>
        <a routerLink="/finance">{{ locale.t('Open finance →', 'إدارة المالية ←', 'Finanzen öffnen →') }}</a>
      </article>
      <article class="card">
        <h2>{{ t('Inventory & purchasing', 'المخزون والمشتريات') }}</h2>
        <p>{{ t('Stock balances, transfers, stocktakes, suppliers and purchase orders.', 'أرصدة المخزون والنقل والجرد والموردون وطلبات الشراء.') }}</p>
        <a routerLink="/inventory">{{ t('Open inventory →', 'إدارة المخزون ←') }}</a>
      </article>
      <article class="card">
        <h2>{{ t('Customers & relationships', 'العملاء والعلاقات') }}</h2>
        <p>
          {{
            t(
              'Customers, contacts, notes and activity history.',
              'العملاء وجهات الاتصال والملاحظات وسجل التواصل.'
            )
          }}
        </p>
        <a routerLink="/crm/customers">{{
          t('Open customers →', 'إدارة العملاء ←')
        }}</a>
      </article>
      <article class="card">
        <h2>{{ t('Sales & invoicing', 'المبيعات والفوترة') }}</h2>
        <p>
          {{
            t(
              'Quotations, orders, invoices, payments and PDF documents.',
              'عروض الأسعار وأوامر البيع والفواتير والدفعات ومستندات PDF.'
            )
          }}
        </p>
        <a routerLink="/sales">{{ t('Open sales →', 'إدارة المبيعات ←') }}</a>
      </article>
      <article class="card">
        <h2>{{ t('Opportunities', 'الفرص التجارية') }}</h2>
        <p>
          {{
            t(
              'Track value, probability and the next stage of each deal.',
              'تابع قيمة الفرص واحتمال نجاحها ومراحل التفاوض.'
            )
          }}
        </p>
        <a routerLink="/crm/opportunities">{{
          t('Open opportunities →', 'متابعة الفرص ←')
        }}</a>
      </article>
      <article class="card">
        <h2>{{ t('Customer support', 'دعم العملاء') }}</h2>
        <p>
          {{
            t(
              'Follow tickets and complaints through resolution.',
              'تابع التذاكر والشكاوى حتى حلها وإغلاقها.'
            )
          }}
        </p>
        <a routerLink="/crm/tickets">{{
          t('Open tickets →', 'متابعة التذاكر ←')
        }}</a>
      </article>
      <article class="card">
        <h2>{{ t('Reports & data', 'التقارير والبيانات') }}</h2>
        <p>
          {{
            t(
              'Review your CRM overview and import or export customers.',
              'راجع ملخص العملاء والفرص واستورد أو صدّر بيانات العملاء.'
            )
          }}
        </p>
        <a routerLink="/crm/reports">{{
          t('View reports →', 'عرض التقارير ←')
        }}</a>
      </article>
      <article class="card">
        <h2>{{ t('Workspace settings', 'إعدادات مساحة العمل') }}</h2>
        <p>
          {{
            t(
              'Enable CRM, Sales and Inventory, then manage your team permissions.',
              'فعّل CRM والمبيعات والمخزون ثم اضبط صلاحيات فريقك.'
            )
          }}
        </p>
        <a routerLink="/modules">{{
          t('Manage modules →', 'إدارة الوحدات ←')
        }}</a>
      </article>
    </div>
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class DashboardComponent {
  constructor(public locale: LocaleService) {}
  t(en: string, ar: string) {
    return this.locale.t(en, ar);
  }
}
