import {
  ChangeDetectionStrategy,
  Component,
  OnInit,
  signal,
} from '@angular/core';
import { FormsModule } from '@angular/forms';
import { DecimalPipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { finalize } from 'rxjs';
import { ApiService } from '../../core/api/api.service';
import { LocaleService } from '../../core/i18n/locale.service';

interface Line {
  catalog_item_id?: string | null;
  description: string;
  quantity: number;
  unit: string;
  unit_price: number;
  discount_percent: number;
  tax_percent: number;
  total?: string;
}
interface Draft {
  kind: string;
  customer_id: string;
  currency_code: string;
  issue_date: string;
  due_date: string | null;
  notes: string;
  lines: Line[];
  version?: number;
}
interface SalesDocument extends Draft {
  id: string;
  number: string;
  status: string;
  customer: { name: string };
  total: string;
  subtotal: string;
  tax_total: string;
  discount_total: string;
  balance: string;
  paid_total: string;
  transitions: string[];
  can_void_payments?: boolean;
  payments: {
    id: string;
    amount: string;
    method: string;
    paid_at: string;
    reference: string;
    voided?: boolean;
    void_date?: string;
    void_reason?: string;
  }[];
  events: { action: string; created_at: string; details: unknown }[];
}
interface Page<T> {
  data: T[];
  meta: { current_page: number; last_page: number; total: number };
}
interface Customer {
  id: string;
  name: string;
}
interface Catalog {
  id: string;
  name: string;
  price: string;
  unit: string;
  currency_code: string;
}

@Component({
  selector: 'app-sales',
  imports: [FormsModule, DecimalPipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page-head">
      <div>
        <p class="eyebrow">
          MDR · {{ t('Sales workspace', 'مساحة المبيعات') }}
        </p>
        <h1>
          {{ t('Sales, orders & invoices', 'المبيعات والطلبات والفواتير') }}
        </h1>
        <p>
          {{
            t('From quotation to payment.', 'من عرض السعر إلى تحصيل الدفعة.')
          }}
        </p>
      </div>
      <button class="primary" (click)="newDraft()" [disabled]="busy()">
        + {{ t('New document', 'مستند جديد') }}
      </button>
    </div>
    @if (error()) {
      <div class="error" role="alert">{{ error() }}</div>
    }
    @if (message()) {
      <div class="success" role="status">{{ message() }}</div>
    }
    <div class="sales-tabs">
      @for (k of kinds; track k) {
        <button [class.selected]="filter === k" (click)="filter = k; load(1)">
          {{ label(k) }}
        </button>
      }
      <button [class.selected]="filter === ''" (click)="filter = ''; load(1)">
        {{ t('All', 'الكل') }}
      </button>
    </div>
    <div class="card sales-filters">
      <input
        [(ngModel)]="search"
        [placeholder]="t('Search document number', 'ابحث برقم المستند')"
        (keyup.enter)="load(1)"
      /><select [(ngModel)]="statusFilter" aria-label="Status">
        <option value="">{{ t('All statuses', 'كل الحالات') }}</option>
        @for (s of statuses; track s) {
          <option [value]="s">{{ label(s) }}</option>
        }</select
      ><button (click)="load(1)">{{ t('Search', 'بحث') }}</button>
    </div>
    <div class="card table-card">
      <table>
        <thead>
          <tr>
            <th>{{ t('Document', 'المستند') }}</th>
            <th>{{ t('Customer', 'العميل') }}</th>
            <th>{{ t('Date', 'التاريخ') }}</th>
            <th>{{ t('Status', 'الحالة') }}</th>
            <th>{{ t('Total', 'الإجمالي') }}</th>
            <th>{{ t('Balance', 'المتبقي') }}</th>
          </tr>
        </thead>
        <tbody>
          @for (doc of documents(); track doc.id) {
            <tr>
              <td>
                <button class="text-button" (click)="open(doc.id)">
                  {{ doc.number }}</button
                ><small class="block">{{ label(doc.kind) }}</small>
              </td>
              <td>{{ doc.customer.name }}</td>
              <td>{{ doc.issue_date }}</td>
              <td>
                <span class="badge" [class.positive]="doc.status === 'paid'">{{
                  label(doc.status)
                }}</span>
              </td>
              <td>{{ doc.total | number: '1.2-4' }} {{ doc.currency_code }}</td>
              <td>
                {{
                  doc.kind === 'invoice' ? (doc.balance | number: '1.2-4') : '—'
                }}
              </td>
            </tr>
          } @empty {
            <tr>
              <td colspan="6">
                {{
                  loading()
                    ? t('Loading…', 'جاري التحميل…')
                    : t(
                        'No documents found. Create your first quotation.',
                        'لا توجد مستندات. أنشئ عرض السعر الأول.'
                      )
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
        ><span>{{ page() }} / {{ lastPage() }} · {{ count() }}</span
        ><button
          (click)="load(page() + 1)"
          [disabled]="page() >= lastPage() || loading()"
        >
          {{ t('Next', 'التالي') }}
        </button>
      </div>
    </div>
    @if (editor()) {
      <section class="card document-editor">
        <h2>
          {{
            editingId
              ? t('Edit draft', 'تعديل المسودة')
              : t('New document', 'مستند جديد')
          }}
        </h2>
        <form #f="ngForm" (ngSubmit)="save(f.valid === true)">
          <div class="grid form-fields">
            <label
              >{{ t('Type', 'النوع')
              }}<select
                name="kind"
                [(ngModel)]="draft.kind"
                [disabled]="!!editingId"
              >
                @for (k of kinds; track k) {
                  <option [value]="k">{{ label(k) }}</option>
                }
              </select></label
            >
            <label
              >{{ t('Find customer', 'بحث عن عميل')
              }}<input
                name="customerSearch"
                [(ngModel)]="customerSearch"
                (input)="findCustomers()"
            /></label>
            <label
              >{{ t('Customer', 'العميل')
              }}<select
                name="customer"
                [(ngModel)]="draft.customer_id"
                required
              >
                <option value="">
                  {{ t('Select customer', 'اختر العميل') }}
                </option>
                @for (c of customers(); track c.id) {
                  <option [value]="c.id">{{ c.name }}</option>
                }
              </select></label
            >
            <label
              >{{ t('Currency', 'العملة')
              }}<select
                name="currency"
                [(ngModel)]="draft.currency_code"
                required
              >
                @for (c of currencies(); track c.code) {
                  <option [value]="c.code">{{ c.code }}</option>
                }
              </select></label
            >
            <label
              >{{ t('Issue date', 'تاريخ الإصدار')
              }}<input
                type="date"
                name="date"
                [(ngModel)]="draft.issue_date"
                required /></label
            ><label
              >{{ t('Due / expiry date', 'تاريخ الاستحقاق / الصلاحية')
              }}<input
                type="date"
                name="due"
                [(ngModel)]="draft.due_date"
                [min]="draft.issue_date"
            /></label>
          </div>
          <div class="sales-filters">
            <input
              name="catalogSearch"
              [(ngModel)]="catalogSearch"
              [placeholder]="t('Search catalog', 'بحث في الكتالوج')"
              (input)="findCatalog()"
            /><select name="catalog" [(ngModel)]="catalogId">
              <option value="">
                {{ t('Product or service', 'منتج أو خدمة') }}
              </option>
              @for (c of catalog(); track c.id) {
                <option [value]="c.id">
                  {{ c.name }} · {{ c.price }} {{ c.currency_code }}
                </option>
              }</select
            ><button
              type="button"
              (click)="addCatalog()"
              [disabled]="!catalogId"
            >
              {{ t('Add', 'إضافة') }}
            </button>
          </div>
          <div class="table-card">
            <table class="line-editor">
              <thead>
                <tr>
                  <th>{{ t('Description', 'الوصف') }}</th>
                  <th>{{ t('Qty', 'الكمية') }}</th>
                  <th>{{ t('Unit', 'الوحدة') }}</th>
                  <th>{{ t('Unit price', 'سعر الوحدة') }}</th>
                  <th>{{ t('Discount %', 'الخصم %') }}</th>
                  <th>{{ t('Tax %', 'الضريبة %') }}</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                @for (line of draft.lines; track $index; let i = $index) {
                  <tr>
                    <td>
                      <input
                        [name]="'description' + i"
                        [(ngModel)]="line.description"
                        required
                        maxlength="500"
                        aria-label="Description"
                      />
                    </td>
                    <td>
                      <input
                        type="number"
                        [name]="'qty' + i"
                        [(ngModel)]="line.quantity"
                        min="0.0001"
                        max="1000000"
                        step="0.0001"
                        required
                        aria-label="Quantity"
                      />
                    </td>
                    <td>
                      <input
                        [name]="'unit' + i"
                        [(ngModel)]="line.unit"
                        maxlength="50"
                        aria-label="Unit"
                      />
                    </td>
                    <td>
                      <input
                        type="number"
                        [name]="'price' + i"
                        [(ngModel)]="line.unit_price"
                        min="0"
                        max="1000000000"
                        step="0.0001"
                        required
                        aria-label="Unit price"
                      />
                    </td>
                    <td>
                      <input
                        type="number"
                        [name]="'discount' + i"
                        [(ngModel)]="line.discount_percent"
                        min="0"
                        max="100"
                        step="0.01"
                        required
                        aria-label="Discount %"
                      />
                    </td>
                    <td>
                      <input
                        type="number"
                        [name]="'tax' + i"
                        [(ngModel)]="line.tax_percent"
                        min="0"
                        max="100"
                        step="0.01"
                        required
                        aria-label="Tax %"
                      />
                    </td>
                    <td>
                      <button
                        type="button"
                        (click)="draft.lines.splice(i, 1)"
                        [disabled]="draft.lines.length === 1"
                      >
                        {{ t('Remove', 'حذف') }}
                      </button>
                    </td>
                  </tr>
                }
              </tbody>
            </table>
          </div>
          <button
            type="button"
            (click)="draft.lines.push(blankLine())"
            [disabled]="draft.lines.length >= 100"
          >
            + {{ t('Add line', 'إضافة بند') }}
          </button>
          <label class="notes-field"
            >{{ t('Notes / terms', 'ملاحظات / شروط')
            }}<textarea
              name="notes"
              [(ngModel)]="draft.notes"
              maxlength="5000"
              rows="3"
            ></textarea>
          </label>
          <p class="muted">
            {{
              t(
                'Discount applies before tax. Final totals are calculated when saved.',
                'يُطبّق الخصم قبل الضريبة. تُحسب المجاميع النهائية عند الحفظ.'
              )
            }}
          </p>
          <div class="form-actions">
            <button class="primary" [disabled]="busy() || !f.valid">
              {{
                busy()
                  ? t('Saving…', 'جاري الحفظ…')
                  : t('Save draft', 'حفظ المسودة')
              }}</button
            ><button
              type="button"
              (click)="editor.set(false)"
              [disabled]="busy()"
            >
              {{ t('Cancel', 'إلغاء') }}
            </button>
          </div>
        </form>
      </section>
    }
    @if (selected(); as doc) {
      <section class="card document-detail">
        <div class="page-head">
          <div>
            <p class="eyebrow">{{ label(doc.kind) }}</p>
            <h2>{{ doc.number }}</h2>
            <span class="badge">{{ label(doc.status) }}</span>
          </div>
          <button (click)="selected.set(null)">
            {{ t('Close', 'إغلاق') }}
          </button>
        </div>
        <p>
          <strong>{{ doc.customer.name }}</strong> · {{ doc.issue_date }}
          @if (doc.due_date) {
            · {{ t('Due', 'الاستحقاق') }} {{ doc.due_date }}
          }
        </p>
        <div class="form-actions">
          @if (doc.status === 'draft') {
            <button (click)="edit(doc)" [disabled]="busy()">
              {{ t('Edit draft', 'تعديل المسودة') }}
            </button>
          }
          @for (s of doc.transitions; track s) {
            <button (click)="transition(doc, s)" [disabled]="busy()">
              {{ label(s) }}
            </button>
          }
          @if (
            (doc.kind === 'quote' && doc.status === 'accepted') ||
            (doc.kind === 'order' &&
              (doc.status === 'confirmed' || doc.status === 'fulfilled'))
          ) {
            <button class="primary" (click)="convert(doc)" [disabled]="busy()">
              {{
                doc.kind === 'quote'
                  ? t('Create order', 'إنشاء أمر بيع')
                  : t('Create invoice', 'إنشاء فاتورة')
              }}
            </button>
          }
          <button (click)="download(doc)" [disabled]="busy()">
            {{ t('Download PDF', 'تنزيل PDF') }}
          </button>
        </div>
        <div class="table-card">
          <table>
            <thead>
              <tr>
                <th>{{ t('Description', 'الوصف') }}</th>
                <th>{{ t('Quantity', 'الكمية') }}</th>
                <th>{{ t('Unit price', 'سعر الوحدة') }}</th>
                <th>{{ t('Discount %', 'الخصم %') }}</th>
                <th>{{ t('Tax %', 'الضريبة %') }}</th>
                <th>{{ t('Total', 'المجموع') }}</th>
              </tr>
            </thead>
            <tbody>
              @for (l of doc.lines; track $index) {
                <tr>
                  <td>{{ l.description }}</td>
                  <td>{{ l.quantity }} {{ l.unit }}</td>
                  <td>{{ l.unit_price }}</td>
                  <td>{{ l.discount_percent }}</td>
                  <td>{{ l.tax_percent }}</td>
                  <td>{{ l.total }}</td>
                </tr>
              }
            </tbody>
          </table>
        </div>
        <div class="grid sales-summary">
          <div>
            <small>{{ t('Subtotal', 'المجموع الفرعي') }}</small
            ><strong>{{ doc.subtotal | number: '1.2-4' }}</strong>
          </div>
          <div>
            <small>{{ t('Discount', 'الخصم') }}</small
            ><strong>{{ doc.discount_total | number: '1.2-4' }}</strong>
          </div>
          <div>
            <small>{{ t('Tax', 'الضريبة') }}</small
            ><strong>{{ doc.tax_total | number: '1.2-4' }}</strong>
          </div>
          <div>
            <small>{{ t('Total', 'الإجمالي') }}</small
            ><strong
              >{{ doc.total | number: '1.2-4' }} {{ doc.currency_code }}</strong
            >
          </div>
        </div>
        @if (doc.notes) {
          <p class="preserve-lines">{{ doc.notes }}</p>
        }
        @if (doc.kind === 'invoice') {
          <h3>
            {{ t('Payments', 'الدفعات') }} · {{ t('Balance', 'المتبقي') }}
            {{ doc.balance | number: '1.2-4' }} {{ doc.currency_code }}
          </h3>
          @for (p of doc.payments; track p.id) {
            <div class="list-row">
              <span
                >{{ p.paid_at }} · {{ label(p.method) }} ·
                {{ p.reference }}</span
              ><strong>{{ p.amount }}</strong>
              @if(p.voided){<span>{{locale.t('Voided','ملغاة','Storniert')}} · {{p.void_date}} · {{p.void_reason}}</span>}
              @else if(doc.can_void_payments){<button (click)="voidPaymentId=p.id; voidReason=''; voidDate=today" [disabled]="busy()">{{locale.t('Correct mistaken payment','تصحيح تحصيل خاطئ','Fehlerhafte Zahlung korrigieren')}}</button>}
            </div>
          }
          @if(voidPaymentId){<form class="card form-fields" (ngSubmit)="voidPayment(doc)" #vf="ngForm">
            <h3>{{locale.t('Void mistaken payment record','إلغاء تسجيل تحصيل خاطئ','Fehlerhaften Zahlungseintrag stornieren')}}</h3>
            <p>{{locale.t('This preserves the original record and reverses its finance entry when booked. No money is refunded. A real return or refund needs its own business process.','سيُحفظ السجل الأصلي ويُعكس قيده المالي إن كان مرحلًا. لا يُرد أي مبلغ فعليًا. المرتجع أو رد الأموال الفعلي يحتاج إجراءه الخاص.','Der Originaleintrag bleibt erhalten; eine vorhandene Finanzbuchung wird storniert. Es wird kein Geld erstattet. Eine echte Retoure oder Erstattung benötigt einen eigenen Ablauf.')}}</p>
            <label>{{locale.t('Correction date','تاريخ التصحيح','Korrekturdatum')}}<input type="date" name="voidDate" [(ngModel)]="voidDate" [max]="today" required /></label>
            <label>{{locale.t('Reason','السبب','Grund')}}<input name="voidReason" [(ngModel)]="voidReason" required maxlength="500" /></label>
            <button [disabled]="busy() || vf.invalid">{{locale.t('Confirm correction','تأكيد التصحيح','Korrektur bestätigen')}}</button><button type="button" (click)="voidPaymentId=''" [disabled]="busy()">{{locale.t('Cancel','إلغاء','Abbrechen')}}</button>
          </form>}
          @if (doc.status === 'issued' || doc.status === 'partially_paid') {
            <form
              class="grid form-fields payment-form"
              #pf="ngForm"
              (ngSubmit)="pay(doc)"
            >
              <label
                >{{ t('Amount', 'المبلغ')
                }}<input
                  type="number"
                  name="amount"
                  [(ngModel)]="payment.amount"
                  min="0.0001"
                  [max]="doc.balance"
                  step="0.0001"
                  required /></label
              ><label
                >{{ t('Payment date', 'تاريخ الدفعة')
                }}<input
                  type="date"
                  name="paidAt"
                  [(ngModel)]="payment.paid_at"
                  [max]="today"
                  required /></label
              ><label
                >{{ t('Method', 'الطريقة')
                }}<select name="method" [(ngModel)]="payment.method">
                  @for (m of methods; track m) {
                    <option [value]="m">{{ label(m) }}</option>
                  }
                </select></label
              ><label
                >{{ t('Reference', 'المرجع')
                }}<input
                  name="reference"
                  [(ngModel)]="payment.reference"
                  maxlength="255" /></label
              ><button class="primary" [disabled]="busy() || !pf.valid">
                {{ t('Record payment', 'تسجيل دفعة') }}
              </button>
            </form>
          }
        }
        <h3>{{ t('Change history', 'سجل التغييرات') }}</h3>
        @for (e of doc.events; track $index) {
          <details class="timeline-item">
            <summary>{{ label(e.action) }} · {{ e.created_at }}</summary>
            <p>{{ historySummary(e.details) }}</p>
          </details>
        }
      </section>
    }
  `,
})
export class SalesComponent implements OnInit {
  readonly documents = signal<SalesDocument[]>([]);
  readonly selected = signal<SalesDocument | null>(null);
  readonly customers = signal<Customer[]>([]);
  readonly catalog = signal<Catalog[]>([]);
  readonly currencies = signal<{ code: string }[]>([]);
  readonly loading = signal(false);
  readonly busy = signal(false);
  readonly error = signal('');
  readonly message = signal('');
  readonly editor = signal(false);
  readonly page = signal(1);
  readonly lastPage = signal(1);
  readonly count = signal(0);
  readonly kinds = ['quote', 'order', 'invoice'];
  readonly statuses = [
    'draft',
    'sent',
    'accepted',
    'rejected',
    'confirmed',
    'fulfilled',
    'issued',
    'partially_paid',
    'paid',
    'cancelled',
  ];
  readonly methods = ['cash', 'bank_transfer', 'card', 'other'];
  readonly today = new Date().toLocaleDateString('en-CA');
  filter = '';
  statusFilter = '';
  search = '';
  customerSearch = '';
  catalogSearch = '';
  catalogId = '';
  editingId: string | null = null;
  private defaultCurrency = 'EUR';
  draft: Draft = this.emptyDraft();
  payment = {
    amount: 0,
    paid_at: this.today,
    method: 'bank_transfer',
    reference: '',
  };
  private paymentKey = crypto.randomUUID();
  voidPaymentId=''; voidReason=''; voidDate=this.today;
  private listRequest = 0;
  private customerRequest = 0;
  private catalogRequest = 0;
  constructor(
    private api: ApiService,
    public locale: LocaleService,
  ) {}
  t(en: string, ar: string) {
    return this.locale.t(en, ar);
  }
  label(v: string) {
    const labels: Record<string, string> = {
      quote: 'عرض سعر',
      order: 'أمر بيع',
      invoice: 'فاتورة',
      draft: 'مسودة',
      sent: 'مرسل',
      accepted: 'مقبول',
      rejected: 'مرفوض',
      confirmed: 'مؤكد',
      fulfilled: 'منفذ',
      issued: 'صادرة',
      partially_paid: 'مدفوعة جزئياً',
      paid: 'مدفوعة',
      cancelled: 'ملغى',
      cash: 'نقداً',
      bank_transfer: 'تحويل بنكي',
      card: 'بطاقة',
      other: 'أخرى',
      created: 'إنشاء',
      updated: 'تعديل',
      status_changed: 'تغيير الحالة',
      converted: 'تحويل',
      created_from: 'إنشاء من مستند',
      payment_recorded: 'تسجيل دفعة',
    };
    return this.locale.t(v.replaceAll('_', ' '), labels[v] || v);
  }
  ngOnInit() {
    this.load();
    this.api
      .get<{ data: { currencies: { code: string }[]; defaults?: {currency_code:string} } }>('/reference-data')
      .subscribe({
        next: (r) => {this.currencies.set(r.data.currencies);this.defaultCurrency=r.data.defaults?.currency_code||'EUR';},
        error: (e) => this.fail(e),
      });
  }
  blankLine(): Line {
    return {
      description: '',
      quantity: 1,
      unit: '',
      unit_price: 0,
      discount_percent: 0,
      tax_percent: 0,
    };
  }
  emptyDraft(): Draft {
    return {
      kind: 'quote',
      customer_id: '',
      currency_code: this.defaultCurrency,
      issue_date: new Date().toLocaleDateString('en-CA'),
      due_date: null,
      notes: '',
      lines: [this.blankLine()],
    };
  }
  newDraft() {
    this.editingId = null;
    this.draft = this.emptyDraft();
    if (this.filter) this.draft.kind = this.filter;
    this.selected.set(null);
    this.editor.set(true);
    this.error.set('');
    this.findCustomers();
    this.findCatalog();
  }
  load(page = 1) {
    const request = ++this.listRequest;
    this.loading.set(true);
    const params = new URLSearchParams({
      kind: this.filter,
      status: this.statusFilter,
      search: this.search,
      page: String(page),
    });
    this.api.get<Page<SalesDocument>>('/sales/documents?' + params).subscribe({
      next: (r) => {
        if (request !== this.listRequest) return;
        this.documents.set(r.data);
        this.page.set(r.meta.current_page);
        this.lastPage.set(r.meta.last_page);
        this.count.set(r.meta.total);
        this.loading.set(false);
      },
      error: (e) => {
        if (request === this.listRequest) {
          this.loading.set(false);
          this.fail(e);
        }
      },
    });
  }
  findCustomers() {
    const request = ++this.customerRequest;
    this.api
      .get<Page<Customer>>(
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
  findCatalog() {
    const request = ++this.catalogRequest;
    this.api
      .get<Page<Catalog>>(
        '/catalog-items?status=active&per_page=100&search=' +
          encodeURIComponent(this.catalogSearch),
      )
      .subscribe({
        next: (r) => {
          if (request === this.catalogRequest) this.catalog.set(r.data);
        },
        error: (e) => this.fail(e),
      });
  }
  addCatalog() {
    const item = this.catalog().find((i) => i.id === this.catalogId);
    if (!item) return;
    if (item.currency_code !== this.draft.currency_code) {
      this.error.set(
        this.t(
          'Choose the same currency as the catalog item.',
          'اختر نفس عملة عنصر الكتالوج.',
        ),
      );
      return;
    }
    const line = {
      ...this.blankLine(),
      catalog_item_id: item.id,
      description: item.name,
      unit: item.unit || '',
      unit_price: Number(item.price),
    };
    if (this.draft.lines.length === 1 && !this.draft.lines[0].description)
      this.draft.lines = [line];
    else if (this.draft.lines.length < 100) this.draft.lines.push(line);
    this.catalogId = '';
  }
  open(id: string) {
    if (this.busy()) return;
    this.busy.set(true);
    this.error.set('');
    this.api
      .get<{ data: SalesDocument }>('/sales/documents/' + id)
      .pipe(finalize(() => this.busy.set(false)))
      .subscribe({
        next: (r) => {
          this.selected.set(r.data);
          this.editor.set(false);
          this.voidPaymentId='';
          this.payment.amount = Number(r.data.balance);
          this.paymentKey = crypto.randomUUID();
        },
        error: (e) => this.fail(e),
      });
  }
  edit(doc: SalesDocument) {
    this.editingId = doc.id;
    this.draft = {
      kind: doc.kind,
      customer_id: doc.customer_id,
      currency_code: doc.currency_code,
      issue_date: doc.issue_date,
      due_date: doc.due_date,
      notes: doc.notes || '',
      version: doc.version,
      lines: doc.lines.map((l) => ({
        catalog_item_id: l.catalog_item_id,
        description: l.description,
        quantity: Number(l.quantity),
        unit: l.unit || '',
        unit_price: Number(l.unit_price),
        discount_percent: Number(l.discount_percent),
        tax_percent: Number(l.tax_percent),
      })),
    };
    this.customers.set(
      doc.customer_id ? [{ id: doc.customer_id, name: doc.customer.name }] : [],
    );
    this.findCatalog();
    this.editor.set(true);
  }
  save(valid: boolean) {
    if (!valid || this.busy()) return;
    this.busy.set(true);
    this.error.set('');
    const payload = { ...this.draft, due_date: this.draft.due_date || null };
    const request = this.editingId
      ? this.api.put<{ data: SalesDocument }>(
          '/sales/documents/' + this.editingId,
          payload,
        )
      : this.api.post<{ data: SalesDocument }>('/sales/documents', payload);
    request.pipe(finalize(() => this.busy.set(false))).subscribe({
      next: (r) => {
        this.selected.set(r.data);
        this.editor.set(false);
        this.message.set(this.t('Draft saved.', 'تم حفظ المسودة.'));
        this.load();
      },
      error: (e) => this.fail(e),
    });
  }
  transition(doc: SalesDocument, status: string) {
    if (
      !confirm(
        this.t('Change document status to ', 'تغيير حالة المستند إلى ') +
          this.label(status) +
          '?',
      )
    )
      return;
    this.mutate(doc.id + '/status', { status, version: doc.version });
  }
  convert(doc: SalesDocument) {
    this.mutate(doc.id + '/convert', {});
  }
  pay(doc: SalesDocument) {
    this.mutate(
      doc.id + '/payments',
      { ...this.payment, idempotency_key: this.paymentKey },
      true,
    );
  }
  voidPayment(doc: SalesDocument) {
    if(this.busy() || !this.voidPaymentId || !this.voidReason.trim())return;
    this.busy.set(true);this.error.set('');
    this.api.post<{data:SalesDocument}>('/sales/documents/'+doc.id+'/payments/'+this.voidPaymentId+'/void',{void_date:this.voidDate,reason:this.voidReason}).pipe(finalize(()=>this.busy.set(false))).subscribe({next:r=>{this.selected.set(r.data);this.voidPaymentId='';this.paymentKey=crypto.randomUUID();this.payment.amount=Number(r.data.balance);this.load(this.page());},error:e=>this.fail(e)});
  }
  historySummary(value: unknown): string {
    const details = value as {
      from?: string;
      to?: string;
      number?: string;
      amount?: string;
      method?: string;
      before?: { total?: string };
      after?: { total?: string; currency_code?: string };
    };
    if (details.from && details.to)
      return this.label(details.from) + ' → ' + this.label(details.to);
    if (details.number)
      return this.t('Linked document: ', 'المستند المرتبط: ') + details.number;
    if (details.amount)
      return (
        this.t('Amount: ', 'المبلغ: ') +
        details.amount +
        ' · ' +
        this.label(details.method || 'other')
      );
    if (details.after?.total !== undefined)
      return (
        this.t('Total: ', 'الإجمالي: ') +
        (details.before?.total ? details.before.total + ' → ' : '') +
        details.after.total +
        ' ' +
        (details.after.currency_code || '')
      );
    return this.t(
      'Document activity recorded.',
      'تم تسجيل العملية على المستند.',
    );
  }
  private mutate(path: string, body: unknown, payment = false) {
    if (this.busy()) return;
    this.busy.set(true);
    this.error.set('');
    this.api
      .post<{ data: SalesDocument }>('/sales/documents/' + path, body)
      .pipe(finalize(() => this.busy.set(false)))
      .subscribe({
        next: (r) => {
          this.selected.set(r.data);
          this.message.set(this.t('Saved successfully.', 'تم الحفظ بنجاح.'));
          if (payment) {
            this.paymentKey = crypto.randomUUID();
            this.payment.amount = Number(r.data.balance);
          }
          this.load(this.page());
        },
        error: (e) => this.fail(e),
      });
  }
  download(doc: SalesDocument) {
    this.busy.set(true);
    this.api
      .download(
        '/sales/documents/' + doc.id + '/pdf?locale=' + this.locale.locale(),
      )
      .pipe(finalize(() => this.busy.set(false)))
      .subscribe({
        next: (blob) => {
          const url = URL.createObjectURL(blob);
          const a = document.createElement('a');
          a.href = url;
          a.download = doc.number + '.pdf';
          a.click();
          setTimeout(() => URL.revokeObjectURL(url), 1000);
        },
        error: (e) => this.fail(e),
      });
  }
  private fail(e: HttpErrorResponse) {
    const details = e.error?.errors;
    this.error.set(
      details
        ? Object.values(details).flat().join(' ')
        : e.error?.message ||
            this.t(
              'Request failed. Check permissions and module activation.',
              'تعذّر الطلب. تحقق من الصلاحيات وتفعيل الوحدة.',
            ),
    );
  }
}
