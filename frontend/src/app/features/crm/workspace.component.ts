import {
  Component,
  ChangeDetectionStrategy,
  OnInit,
  signal,
} from '@angular/core';
import { FormsModule } from '@angular/forms';
import { DecimalPipe } from '@angular/common';
import { ActivatedRoute } from '@angular/router';
import { HttpErrorResponse } from '@angular/common/http';
import { finalize } from 'rxjs';
import { ApiService } from '../../core/api/api.service';
import { LocaleService } from '../../core/i18n/locale.service';
interface RecordData {
  id?: string;
  customer_id: string;
  customer_name?: string;
  title: string;
  description: string;
  stage: string;
  value: number;
  currency_code: string;
  probability: number;
  expected_close_date: string | null;
  type: string;
  status: string;
  priority: string;
  resolution: string;
}
@Component({
  selector: 'app-crm-workspace',
  imports: [FormsModule, DecimalPipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page-head">
      <div>
        <p class="eyebrow">MDR · CRM</p>
        <h1>{{ title() }}</h1>
      </div>
      @if (mode !== 'reports') {
        <button class="primary" (click)="reset()">
          + {{ t('New', 'جديد') }}
        </button>
      }
    </div>
    @if (error()) {
      <div class="error" role="alert">{{ error() }}</div>
    }
    @if (message()) {
      <div class="success">{{ message() }}</div>
    }
    @if (mode === 'reports') {
      <div class="card">
        <h2>{{ t('CRM overview', 'نظرة عامة على العملاء') }}</h2>
        <p>
          {{ t('Customers', 'العملاء') }}:
          <strong>{{ report()?.customers ?? '—' }}</strong>
        </p>
        <button (click)="loadReport()">{{ t('Refresh', 'تحديث') }}</button>
        @if (report(); as r) {
          <div class="grid report-grid">
            @for (group of reportGroups; track group.key) {
              <section>
                <h3>{{ t(group.en, group.ar) }}</h3>
                <table>
                  <thead>
                    <tr>
                      <th>{{ t('Status / stage', 'الحالة / المرحلة') }}</th>
                      <th>{{ t('Count', 'العدد') }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    @for (row of r[group.key]; track $index) {
                      <tr>
                        <td>{{ label(row.status || row.stage) }}</td>
                        <td>{{ row.count }}</td>
                      </tr>
                    } @empty {
                      <tr>
                        <td colspan="2">
                          {{ t('No data yet', 'لا توجد بيانات بعد') }}
                        </td>
                      </tr>
                    }
                  </tbody>
                </table>
              </section>
            }
          </div>
          <h3>
            {{ t('Opportunity pipeline by currency', 'الفرص حسب العملة') }}
          </h3>
          <div class="table-card">
            <table>
              <thead>
                <tr>
                  <th>{{ t('Currency', 'العملة') }}</th>
                  <th>{{ t('Stage', 'المرحلة') }}</th>
                  <th>{{ t('Count', 'العدد') }}</th>
                  <th>{{ t('Value', 'القيمة') }}</th>
                </tr>
              </thead>
              <tbody>
                @for (row of r.opportunities; track $index) {
                  <tr>
                    <td>{{ row.currency_code }}</td>
                    <td>{{ label(row.stage) }}</td>
                    <td>{{ row.count }}</td>
                    <td>{{ row.value | number: '1.2-2' }}</td>
                  </tr>
                }
              </tbody>
            </table>
          </div>
        }
      </div>
      <div class="card document-editor">
        <h2>{{ t('Customer import & export', 'استيراد وتصدير العملاء') }}</h2>
        <p>
          {{
            t(
              'UTF-8 CSV. Imports create new customers, up to 500 rows, and reject the whole file if any row is invalid.',
              'ملفات CSV بترميز UTF-8. ينشئ الاستيراد عملاء جدد، حتى 500 صف، ويُرفض الملف بالكامل إذا احتوى صفاً غير صالح.'
            )
          }}
        </p>
        <div class="form-actions">
          <button (click)="template()">
            {{ t('Download template', 'تنزيل القالب') }}</button
          ><button (click)="exportCustomers()" [disabled]="busy()">
            {{ t('Export customers', 'تصدير العملاء') }}
          </button>
        </div>
        <label class="notes-field"
          >{{ t('Choose CSV file', 'اختر ملف CSV')
          }}<input
            type="file"
            accept=".csv,text/csv"
            (change)="readCsv($event)"
        /></label>
        @if (csv) {
          <p>{{ fileName }}</p>
          <button
            class="primary"
            (click)="importCustomers()"
            [disabled]="busy()"
          >
            {{ t('Import new customers', 'استيراد عملاء جدد') }}
          </button>
        }
      </div>
    } @else {
      <div class="card sales-filters">
        <input
          [(ngModel)]="search"
          [placeholder]="t('Search title', 'بحث بالعنوان')"
          (keyup.enter)="load(1)"
        /><select [(ngModel)]="statusFilter" aria-label="Status">
          <option value="">{{ t('All', 'الكل') }}</option>
          @for (s of stages(); track s) {
            <option [value]="s">{{ label(s) }}</option>
          }</select
        ><button (click)="load(1)">{{ t('Search', 'بحث') }}</button>
      </div>
      <div class="grid crm-grid">
        <form class="card form-card" #f="ngForm" (ngSubmit)="save()">
          <h2>{{ form.id ? t('Edit', 'تعديل') : t('Create', 'إنشاء') }}</h2>
          <label
            >{{ t('Title', 'العنوان')
            }}<input
              name="title"
              [(ngModel)]="form.title"
              required
              maxlength="255"
          /></label>
          <label
            >{{ t('Find customer', 'ابحث عن عميل')
            }}<input
              name="customerSearch"
              [(ngModel)]="customerSearch"
              (input)="findCustomers()"
          /></label>
          <label
            >{{ t('Customer', 'العميل')
            }}<select name="customer" [(ngModel)]="form.customer_id" required>
              <option value="">
                {{ t('Choose customer', 'اختر العميل') }}
              </option>
              @for (c of customers(); track c.id) {
                <option [value]="c.id">{{ c.name }}</option>
              }
            </select></label
          >
          @if (mode === 'opportunities') {
            <label
              >{{ t('Stage', 'المرحلة')
              }}<select name="stage" [(ngModel)]="form.stage">
                @for (s of stages(); track s) {
                  <option [value]="s">{{ label(s) }}</option>
                }
              </select></label
            >
            <label
              >{{ t('Value', 'القيمة')
              }}<input
                type="number"
                name="value"
                [(ngModel)]="form.value"
                min="0"
                max="999999999999"
                step="0.01"
                required
            /></label>
            <label
              >{{ t('Currency', 'العملة')
              }}<select
                name="currency"
                [(ngModel)]="form.currency_code"
                required
              >
                @for (c of currencies(); track c.code) {
                  <option [value]="c.code">{{ c.code }}</option>
                }
              </select></label
            >
            <label
              >{{ t('Probability %', 'احتمال النجاح %')
              }}<input
                type="number"
                name="probability"
                [(ngModel)]="form.probability"
                min="0"
                max="100"
                step="1"
                required
            /></label>
            <label
              >{{ t('Expected close date', 'تاريخ الإغلاق المتوقع')
              }}<input
                type="date"
                name="expected"
                [(ngModel)]="form.expected_close_date"
            /></label>
          } @else {
            <label
              >{{ t('Type', 'النوع')
              }}<select name="type" [(ngModel)]="form.type">
                <option value="ticket">{{ t('Ticket', 'تذكرة') }}</option>
                <option value="complaint">{{ t('Complaint', 'شكوى') }}</option>
              </select></label
            >
            <label
              >{{ t('Status', 'الحالة')
              }}<select name="status" [(ngModel)]="form.status">
                @for (s of stages(); track s) {
                  <option [value]="s">{{ label(s) }}</option>
                }
              </select></label
            >
            <label
              >{{ t('Priority', 'الأولوية')
              }}<select name="priority" [(ngModel)]="form.priority">
                @for (s of priorities; track s) {
                  <option [value]="s">{{ label(s) }}</option>
                }
              </select></label
            >
            <label
              >{{ t('Resolution', 'الحل')
              }}<textarea
                name="resolution"
                [(ngModel)]="form.resolution"
                [required]="
                  form.status === 'resolved' || form.status === 'closed'
                "
                maxlength="5000"
              ></textarea>
            </label>
          }
          <label
            >{{ t('Description', 'الوصف')
            }}<textarea
              name="description"
              [(ngModel)]="form.description"
              [required]="mode === 'tickets'"
              maxlength="5000"
              rows="3"
            ></textarea>
          </label>
          <div class="form-actions">
            <button class="primary" [disabled]="busy() || !f.valid">
              {{ t('Save', 'حفظ') }}
            </button>
            @if (form.id) {
              <button type="button" (click)="reset()">
                {{ t('Cancel', 'إلغاء') }}
              </button>
            }
          </div>
        </form>
        <div class="card table-card">
          <table>
            <thead>
              <tr>
                <th>{{ t('Title', 'العنوان') }}</th>
                <th>{{ t('Customer', 'العميل') }}</th>
                <th>{{ t('Status', 'الحالة') }}</th>
                <th>
                  {{
                    mode === 'opportunities'
                      ? t('Value', 'القيمة')
                      : t('Priority', 'الأولوية')
                  }}
                </th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              @for (r of records(); track r.id) {
                <tr>
                  <td>{{ r.title }}</td>
                  <td>{{ r.customer_name }}</td>
                  <td>
                    {{ label(mode === 'opportunities' ? r.stage : r.status) }}
                  </td>
                  <td>
                    {{
                      mode === 'opportunities'
                        ? r.value + ' ' + r.currency_code
                        : label(r.priority)
                    }}
                  </td>
                  <td>
                    <button (click)="edit(r)">{{ t('Edit', 'تعديل') }}</button>
                  </td>
                </tr>
              } @empty {
                <tr>
                  <td colspan="5">
                    {{
                      loading()
                        ? t('Loading…', 'جاري التحميل…')
                        : t('No records found.', 'لا توجد سجلات.')
                    }}
                  </td>
                </tr>
              }
            </tbody>
          </table>
          <div class="pagination">
            <button
              (click)="load(page() - 1)"
              [disabled]="page() <= 1 || loading()"
            >
              {{ t('Previous', 'السابق') }}</button
            ><span>{{ page() }} / {{ lastPage() }}</span
            ><button
              (click)="load(page() + 1)"
              [disabled]="page() >= lastPage() || loading()"
            >
              {{ t('Next', 'التالي') }}
            </button>
          </div>
        </div>
      </div>
    }
  `,
})
export class CrmWorkspaceComponent implements OnInit {
  mode = 'opportunities';
  search = '';
  statusFilter = '';
  customerSearch = '';
  csv = '';
  fileName = '';
  readonly records = signal<RecordData[]>([]);
  readonly customers = signal<{ id: string; name: string }[]>([]);
  readonly currencies = signal<{ code: string }[]>([]);
  readonly report = signal<any>(null);
  readonly error = signal('');
  readonly message = signal('');
  readonly busy = signal(false);
  readonly loading = signal(false);
  readonly page = signal(1);
  readonly lastPage = signal(1);
  readonly priorities = ['low', 'normal', 'high', 'urgent'];
  readonly reportGroups = [
    { key: 'customers_by_status', en: 'Customers', ar: 'العملاء' },
    { key: 'leads_by_stage', en: 'Leads', ar: 'العملاء المحتملون' },
    { key: 'tickets_by_status', en: 'Tickets', ar: 'التذاكر' },
  ];
  form: RecordData = this.empty();
  private requestId = 0;
  private customerRequest = 0;
  constructor(
    private api: ApiService,
    private route: ActivatedRoute,
    public locale: LocaleService,
  ) {}
  t(en: string, ar: string) {
    return this.locale.locale() === 'ar' ? ar : en;
  }
  title() {
    return this.mode === 'opportunities'
      ? this.t('Opportunities', 'الفرص التجارية')
      : this.mode === 'tickets'
        ? this.t('Tickets & complaints', 'التذاكر والشكاوى')
        : this.t('CRM reports & data', 'تقارير وبيانات العملاء');
  }
  stages() {
    return this.mode === 'opportunities'
      ? ['new', 'qualified', 'proposal', 'negotiation', 'won', 'lost']
      : ['open', 'in_progress', 'resolved', 'closed'];
  }
  label(v: string) {
    const labels: Record<string, string> = {
      new: 'جديدة',
      qualified: 'مؤهلة',
      proposal: 'عرض مقدم',
      negotiation: 'تفاوض',
      won: 'ناجحة',
      lost: 'خاسرة',
      open: 'مفتوحة',
      in_progress: 'قيد المعالجة',
      resolved: 'محلولة',
      closed: 'مغلقة',
      low: 'منخفضة',
      normal: 'عادية',
      high: 'مرتفعة',
      urgent: 'عاجلة',
      active: 'نشط',
      inactive: 'غير نشط',
      prospect: 'محتمل',
      blocked: 'محظور',
      contacted: 'تم التواصل',
      converted: 'محوّل',
    };
    return this.locale.locale() === 'ar'
      ? labels[v] || v
      : v.replaceAll('_', ' ');
  }
  ngOnInit() {
    this.route.data.subscribe((data) => {
      this.mode = data['mode'];
      this.statusFilter = '';
      this.search = '';
      this.reset();
      if (this.mode === 'reports') this.loadReport();
      else this.load();
    });
    this.api
      .get<{ data: { currencies: { code: string }[] } }>('/reference-data')
      .subscribe({
        next: (r) => this.currencies.set(r.data.currencies),
        error: (e) => this.fail(e),
      });
  }
  empty(): RecordData {
    return {
      customer_id: '',
      title: '',
      description: '',
      stage: 'new',
      value: 0,
      currency_code: 'EUR',
      probability: 0,
      expected_close_date: null,
      type: 'ticket',
      status: 'open',
      priority: 'normal',
      resolution: '',
    };
  }
  reset() {
    this.form = this.empty();
    this.error.set('');
    if (this.mode !== 'reports') this.findCustomers();
  }
  findCustomers() {
    const request = ++this.customerRequest;
    this.api
      .get<{ data: { id: string; name: string }[] }>(
        '/crm/customers?per_page=100&search=' +
          encodeURIComponent(this.customerSearch),
      )
      .subscribe({
        next: (r) => {
          if (request === this.customerRequest) this.customers.set(r.data);
        },
        error: (e) => this.fail(e),
      });
  }
  load(page = 1) {
    const id = ++this.requestId;
    this.loading.set(true);
    this.api
      .get<{
        data: RecordData[];
        meta: { current_page: number; last_page: number };
      }>(
        '/crm/' +
          this.mode +
          '?' +
          new URLSearchParams({
            search: this.search,
            status: this.statusFilter,
            page: String(page),
          }),
      )
      .subscribe({
        next: (r) => {
          if (id !== this.requestId) return;
          this.records.set(r.data);
          this.page.set(r.meta.current_page);
          this.lastPage.set(r.meta.last_page);
          this.loading.set(false);
        },
        error: (e) => {
          this.loading.set(false);
          this.fail(e);
        },
      });
  }
  edit(r: RecordData) {
    this.form = { ...this.empty(), ...r };
    this.customers.set([
      { id: r.customer_id, name: r.customer_name || '' },
      ...this.customers().filter((c) => c.id !== r.customer_id),
    ]);
  }
  save() {
    if (this.busy()) return;
    this.busy.set(true);
    this.error.set('');
    const payload = {
      ...this.form,
      expected_close_date: this.form.expected_close_date || null,
    };
    const request = this.form.id
      ? this.api.put('/crm/' + this.mode + '/' + this.form.id, payload)
      : this.api.post('/crm/' + this.mode, payload);
    request.pipe(finalize(() => this.busy.set(false))).subscribe({
      next: () => {
        this.message.set(this.t('Saved.', 'تم الحفظ.'));
        this.reset();
        this.load();
      },
      error: (e) => this.fail(e),
    });
  }
  loadReport() {
    this.api
      .get<{ data: unknown }>('/crm/reports')
      .subscribe({
        next: (r) => this.report.set(r.data),
        error: (e) => this.fail(e),
      });
  }
  private download(blob: Blob, name: string) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = name;
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }
  template() {
    this.download(
      new Blob(
        ['\uFEFFtype,status,name,company_name,email,phone,address,source\r\n'],
        { type: 'text/csv;charset=utf-8' },
      ),
      'customers-template.csv',
    );
  }
  exportCustomers() {
    this.busy.set(true);
    this.api
      .download('/crm/customers-export')
      .pipe(finalize(() => this.busy.set(false)))
      .subscribe({
        next: (b) => this.download(b, 'customers.csv'),
        error: (e) => this.fail(e),
      });
  }
  async readCsv(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0];
    this.csv = '';
    if (!file) return;
    if (file.size > 2000000) {
      this.error.set(
        this.t(
          'File must be under 2 MB.',
          'يجب أن يكون الملف أصغر من 2 ميغابايت.',
        ),
      );
      return;
    }
    this.csv = await file.text();
    this.fileName = file.name;
  }
  importCustomers() {
    if (this.busy()) return;
    this.busy.set(true);
    this.api
      .post<{ data: { imported: number } }>('/crm/customers-import', {
        csv: this.csv,
      })
      .pipe(finalize(() => this.busy.set(false)))
      .subscribe({
        next: (r) => {
          this.message.set(
            this.t('Imported customers: ', 'عدد العملاء المستوردين: ') +
              r.data.imported,
          );
          this.csv = '';
          this.loadReport();
        },
        error: (e) => this.fail(e),
      });
  }
  private fail(e: HttpErrorResponse) {
    this.error.set(
      e.error?.errors
        ? Object.values(e.error.errors).flat().join(' ')
        : e.error?.message ||
            this.t(
              'Request failed. Check permissions and CRM activation.',
              'تعذّر الطلب. تحقق من الصلاحيات وتفعيل CRM.',
            ),
    );
  }
}
