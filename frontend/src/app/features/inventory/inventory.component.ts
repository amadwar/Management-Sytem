import { TranslatePipe } from '../../core/i18n/translate.pipe';
import { ChangeDetectionStrategy, Component, OnInit, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { DatePipe, DecimalPipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { finalize } from 'rxjs';
import { ApiService } from '../../core/api/api.service';
import { LocaleService } from '../../core/i18n/locale.service';

interface Page<T> { data: T[]; meta: { current_page: number; last_page: number; total: number }; }
interface Master { id?: string; code: string; name: string; status: string; address: string; email: string; phone: string; }
interface Product { id: string; name: string; sku: string; status: string; unit: string; unit_id: string | null; category_id: string | null; minimum_quantity: string; identifiers: { type: string; value: string }[]; }
interface Line { catalog_item_id: string; quantity: string; unit_price: string; discount_percent: string; tax_percent: string; name?: string; unit?: string; total?: string; received_quantity?: string; }
interface Draft { kind: string; warehouse_id: string | null; destination_id: string | null; supplier_id: string | null; source_id: string | null; currency_code: string | null; document_date: string; notes: string; lines: Line[]; idempotency_key: string; }
interface Document extends Draft { id: string; number: string; status: string; version: number; total: string; warehouse_name: string; destination_name: string; supplier: { name: string } | null; source_number: string; transitions: string[]; }
interface StockRow { catalog_item_id: string; name: string; sku: string; unit: string; warehouse_id: string; warehouse_name: string; minimum_quantity: string; quantity: string; }
interface Movement { id: string; name: string; warehouse_name: string; number: string; document_id: string; reason: string; quantity_delta: string; quantity_after: string; created_at: string; }

@Component({
  selector: 'app-inventory',
  imports: [TranslatePipe,FormsModule, DecimalPipe, DatePipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page-head"><div><p class="eyebrow">MDR · {{ t('Operations', 'العمليات') }}</p><h1>{{ t('Inventory & purchasing', 'المخزون والمشتريات') }}</h1></div>
      <button (click)="refresh()" [disabled]="busy() || loading()">{{ t('Refresh', 'تحديث') }}</button></div>
    <nav class="inventory-tabs" [attr.aria-label]="t('Inventory sections', 'أقسام المخزون')">
      @for (tab of tabs; track tab) { <button [class.primary]="mode === tab" [attr.aria-pressed]="mode === tab" (click)="switchTab(tab)" [disabled]="busy()">{{ label(tab) }}</button> }
    </nav>
    @if (error()) { <div class="error" role="alert">{{ error() }}</div> }
    @if (message()) { <div class="success" role="status">{{ message() }}</div> }
    @if (loading()) { <p role="status">{{ t('Loading…', 'جار التحميل…') }}</p> }
    <form class="inventory-filters" (ngSubmit)="load(1)">
      @if (mode !== 'movements') { <label>{{ t('Search', 'بحث') }}<input name="search" [(ngModel)]="search" [placeholder]="mode === 'products' ? t('Name, SKU or scanned code', 'الاسم أو الرمز أو الباركود') : t('Search this section', 'البحث في هذا القسم')" /></label> }
      @if (mode === 'balances' || mode === 'movements') {
        <label>{{ label('warehouses') }}<select name="warehouseFilter" [(ngModel)]="warehouseFilter"><option value="">{{ t('All warehouses', 'كل المستودعات') }}</option>@for (w of warehouses(); track w.id) { <option [value]="w.id">{{ w.name }}</option> }</select></label>
      }
      @if (mode === 'balances') { <label class="check-label"><input name="lowStock" type="checkbox" [(ngModel)]="lowStock" />{{ t('Below minimum only', 'أقل من الحد الأدنى فقط') }}</label> }
      @if (mode === 'documents') { <label>{{ t('Document type', 'نوع المستند') }}<select name="kindFilter" [(ngModel)]="kindFilter"><option value="">{{ t('All types', 'كل الأنواع') }}</option>@for (k of kinds; track k) { <option [value]="k">{{ label(k) }}</option> }</select></label> }
      <button type="submit" [disabled]="loading()">{{ t('Apply', 'تطبيق') }}</button>
      @if (mode === 'documents') { <button type="button" class="primary" (click)="newDocument()" [disabled]="busy()">+ {{ t('New document', 'مستند جديد') }}</button> }
      @if (isMaster()) { <button type="button" class="primary" (click)="editMaster()" [disabled]="busy()">+ {{ t('New record', 'سجل جديد') }}</button> }
    </form>

    @if (masterForm) {
      <form class="card inventory-form" (ngSubmit)="saveMaster()"><h2>{{ label(mode) }}</h2>
        <div class="inventory-fields"><label>{{ t('Code', 'الرمز') }}<input name="code" required maxlength="50" [(ngModel)]="masterForm.code" /></label>
        <label>{{ t('Name', 'الاسم') }}<input name="name" required maxlength="255" [(ngModel)]="masterForm.name" /></label>
        <label>{{ t('Status', 'الحالة') }}<select name="status" [(ngModel)]="masterForm.status"><option value="active">{{ label('active') }}</option><option value="inactive">{{ label('inactive') }}</option></select></label>
        @if (mode === 'suppliers' || mode === 'warehouses') {
          <label>{{ t('Address', 'العنوان') }}<input name="address" [(ngModel)]="masterForm.address" maxlength="2000" /></label>
          <label>{{ t('Email', 'البريد الإلكتروني') }}<input name="email" type="email" [(ngModel)]="masterForm.email" /></label>
          <label>{{ t('Phone', 'الهاتف') }}<input name="phone" [(ngModel)]="masterForm.phone" maxlength="80" /></label>
        }</div>
        <button type="submit" class="primary" [disabled]="busy()">{{ t('Save', 'حفظ') }}</button><button type="button" (click)="masterForm = null" [disabled]="busy()">{{ t('Close', 'إغلاق') }}</button>
      </form>
    }
    @if (productForm) {
      <form class="card inventory-form" (ngSubmit)="saveProduct()"><h2>{{ productForm.name }}</h2>
        <div class="inventory-fields"><label>{{ t('Stock unit', 'وحدة المخزون') }}<select name="unit" required [(ngModel)]="productForm.unit_id"><option [ngValue]="null">{{ t('Select a unit', 'اختر الوحدة') }}</option>@for (u of units(); track u.id) { <option [value]="u.id">{{ u.name }} ({{ u.code }})</option> }</select></label>
        <label>{{ label('categories') }}<select name="category" [(ngModel)]="productForm.category_id"><option [ngValue]="null">—</option>@for (c of categories(); track c.id) { <option [value]="c.id">{{ c.name }}</option> }</select></label>
        <label>{{ t('Minimum per warehouse', 'الحد الأدنى لكل مستودع') }}<input name="minimum" type="number" min="0" step="0.0001" required [(ngModel)]="productForm.minimum_quantity" /></label></div>
        <p>{{ t('The stock unit is fixed once the product is used in a document. Create products in the Catalog first.', 'تثبت وحدة المخزون بعد استخدام المنتج في مستند. أنشئ المنتجات في الكتالوج أولاً.') }}</p>
        @for (code of productForm.identifiers; track $index; let i = $index) {
          <div class="inventory-fields"><label>{{ t('Identifier type', 'نوع الرمز') }}<select [name]="'codeType'+i" [(ngModel)]="code.type"><option value="barcode">{{ t('Barcode', 'باركود') }}</option><option value="qr">QR</option></select></label>
          <label>{{ t('Value', 'القيمة') }}<input [name]="'codeValue'+i" [(ngModel)]="code.value" required maxlength="255" /></label><button type="button" (click)="productForm.identifiers.splice(i,1)">{{ t('Remove', 'حذف') }}</button></div>
        }
        <button type="button" (click)="productForm.identifiers.push({type:'barcode',value:''})" [disabled]="productForm.identifiers.length >= 20">+ {{ t('Identifier', 'رمز') }}</button>
        <button type="submit" class="primary" [disabled]="busy()">{{ t('Save', 'حفظ') }}</button><button type="button" (click)="productForm = null" [disabled]="busy()">{{ t('Close', 'إغلاق') }}</button>
      </form>
    }

    @if (draft) {
      <form class="card inventory-form" (ngSubmit)="saveDocument()"><h2>{{ conversionId ? t('Create order from request', 'إنشاء طلب شراء من الاحتياج') : t('New document', 'مستند جديد') }}</h2>
        <fieldset [disabled]="busy()"><div class="inventory-fields">
          <label>{{ t('Type', 'النوع') }}<select name="kind" [(ngModel)]="draft.kind" (ngModelChange)="changeKind()" [disabled]="!!conversionId || !!draft.source_id">@for (k of kinds; track k) { <option [value]="k">{{ label(k) }}</option> }</select></label>
          <label>{{ t('Date', 'التاريخ') }}<input type="date" name="date" [(ngModel)]="draft.document_date" required /></label>
          @if (stockKind()) { <label>{{ t('Warehouse', 'المستودع') }}<select name="warehouse" [(ngModel)]="draft.warehouse_id" required><option [ngValue]="null">—</option>@for (w of warehouses(); track w.id) { <option [value]="w.id">{{ w.name }}</option> }</select></label> }
          @if (draft.kind === 'transfer') { <label>{{ t('Destination warehouse', 'المستودع المستلم') }}<select name="destination" [(ngModel)]="draft.destination_id" required><option [ngValue]="null">—</option>@for (w of warehouses(); track w.id) { <option [value]="w.id">{{ w.name }}</option> }</select></label> }
          @if (draft.kind === 'order') {
            <label>{{ t('Supplier', 'المورد') }}<select name="supplier" [(ngModel)]="draft.supplier_id" required><option [ngValue]="null">—</option>@for (s of suppliers(); track s.id) { <option [value]="s.id">{{ s.name }}</option> }</select></label>
            <label>{{ t('Currency', 'العملة') }}<select name="currency" [(ngModel)]="draft.currency_code" required>@for (c of currencies(); track c) { <option [value]="c">{{ c }}</option> }</select></label>
          }
          @if (draft.kind === 'receipt') { <p>{{ draft.source_id ? t('Enter the quantities actually received. Remove lines that have not arrived yet.', 'أدخل الكميات المستلمة فعلياً واحذف البنود التي لم تصل بعد.') : t('Select an open order below and use Receive goods to prepare its remaining quantities.', 'اختر طلب شراء مفتوحاً واستخدم استلام البضاعة لتجهيز الكميات المتبقية.') }}</p> }
        </div>
        @if (draft.kind === 'stocktake') { <p>{{ t('Enter the counted absolute quantity for each selected product. Stock changes after saving this draft block posting; create a fresh count in that case.', 'أدخل الكمية الفعلية لكل منتج مختار. إذا تغير المخزون بعد حفظ المسودة، يجب إنشاء جرد جديد.') }}</p> }
        @if (draft.kind === 'adjustment') { <p>{{ t('Use positive quantities for opening stock or additions, negative quantities for issues. A reason is required.', 'استخدم كميات موجبة للرصيد الافتتاحي والإضافات وسالبة للصرف. السبب مطلوب.') }}</p> }
        <div class="table-card"><table><thead><tr><th>{{ t('Product', 'المنتج') }}</th><th>{{ t('Quantity', 'الكمية') }}</th>@if (draft.kind === 'order') { <th>{{ t('Unit price', 'سعر الوحدة') }}</th><th>{{ t('Discount %', 'الخصم %') }}</th><th>{{ t('Tax %', 'الضريبة %') }}</th> }<th></th></tr></thead><tbody>
          @for (line of draft.lines; track $index; let i = $index) {
            <tr><td><select [name]="'item'+i" [(ngModel)]="line.catalog_item_id" [disabled]="!!conversionId || !!draft.source_id" required [attr.aria-label]="t('Product', 'المنتج')"><option value="">—</option>@for (p of stockProducts(); track p.id) { <option [value]="p.id">{{ p.name }} · {{ p.sku }} ({{ p.unit }})</option> }</select></td>
            <td><input [name]="'qty'+i" type="number" step="0.0001" [(ngModel)]="line.quantity" [readonly]="!!conversionId" required [attr.aria-label]="t('Quantity', 'الكمية')" /></td>
            @if (draft.kind === 'order') {
              <td><input [name]="'price'+i" type="number" step="0.0001" min="0" [(ngModel)]="line.unit_price" required [attr.aria-label]="t('Unit price', 'سعر الوحدة')" /></td>
              <td><input [name]="'discount'+i" type="number" step="0.0001" min="0" max="100" [(ngModel)]="line.discount_percent" [attr.aria-label]="t('Discount percent', 'نسبة الخصم')" /></td>
              <td><input [name]="'tax'+i" type="number" step="0.0001" min="0" max="100" [(ngModel)]="line.tax_percent" [attr.aria-label]="t('Tax percent', 'نسبة الضريبة')" /></td>
            }
            <td><button type="button" (click)="draft.lines.splice(i,1)" [disabled]="!!conversionId || draft.lines.length === 1">{{ t('Remove', 'حذف') }}</button></td></tr>
          }
        </tbody></table></div>
        <button type="button" (click)="draft.lines.push(emptyLine())" [disabled]="!!conversionId || !!draft.source_id || draft.lines.length >= 100">+ {{ t('Line', 'بند') }}</button>
        <label>{{ t('Notes / reason', 'ملاحظات / السبب') }}<textarea name="notes" [(ngModel)]="draft.notes" [required]="draft.kind === 'adjustment'" maxlength="5000"></textarea></label>
        <button type="submit" class="primary" [disabled]="draft.kind === 'receipt' && !draft.source_id">{{ t('Save draft', 'حفظ المسودة') }}</button><button type="button" (click)="draft = null">{{ t('Close', 'إغلاق') }}</button>
        </fieldset>
      </form>
    }

    @if (selected(); as d) {
      <section class="card inventory-form"><div class="page-head"><h2>{{ d.number }} · {{ label(d.status) }}</h2><button (click)="selected.set(null)">{{ t('Close', 'إغلاق') }}</button></div>
        <p>{{ label(d.kind) }} · {{ d.document_date }} · {{ d.warehouse_name }} {{ d.destination_name ? '→ '+d.destination_name : '' }} {{ d.supplier?.name }} {{ d.source_number }}</p>
        <p>{{ d.notes }}</p><div class="table-card"><table><thead><tr><th>{{ t('Product', 'المنتج') }}</th><th>{{ t('Quantity', 'الكمية') }}</th><th>{{ t('Unit', 'الوحدة') }}</th>@if (d.kind === 'order') { <th>{{ t('Received', 'المستلم') }}</th><th>{{ t('Line total', 'مجموع البند') }}</th> }</tr></thead><tbody>
          @for (line of d.lines; track line.catalog_item_id) { <tr><td>{{ line.name }}</td><td>{{ line.quantity | number:'1.0-4' }}</td><td>{{ line.unit }}</td>@if (d.kind === 'order') { <td>{{ line.received_quantity | number:'1.0-4' }}</td><td>{{ line.total | number:'1.2-4' }} {{ d.currency_code }}</td> }</tr> }
        </tbody></table></div>
        @if (d.kind === 'order') { <p><strong>{{ t('Total', 'الإجمالي') }}: {{ d.total | number:'1.2-4' }} {{ d.currency_code }}</strong></p> }
        <div class="inventory-actions">@for (state of d.transitions; track state) { <button [class.primary]="state === 'posted' || state === 'ordered'" (click)="transition(d,state)" [disabled]="busy()">{{ actionLabel(state) }}</button> }
        @if (d.kind === 'request' && d.status === 'approved') { <button (click)="fromRequest(d)" [disabled]="busy()">{{ t('Create purchase order', 'إنشاء طلب شراء') }}</button> }
        @if (d.kind === 'order' && (d.status === 'ordered' || d.status === 'partially_received')) { <button class="primary" (click)="receive(d)" [disabled]="busy()">{{ t('Receive goods', 'استلام البضاعة') }}</button> }</div>
        @if (d.status === 'draft') { <p>{{ t('Drafts do not change stock. Check all lines before posting. To correct a draft, cancel it and create a replacement.', 'المسودات لا تغير المخزون. راجع البنود قبل الترحيل. لتصحيح مسودة، ألغها وأنشئ بديلاً.') }}</p> }
      </section>
    }

    <div class="card table-card"><table>
      @if (mode === 'balances') { <thead><tr><th>{{ t('Warehouse', 'المستودع') }}</th><th>{{ t('Product', 'المنتج') }}</th><th>{{ t('On hand', 'المتاح') }}</th><th>{{ t('Minimum', 'الحد الأدنى') }}</th></tr></thead><tbody>@for (r of balances(); track r.warehouse_id+r.catalog_item_id) { <tr><td>{{ r.warehouse_name }}</td><td>{{ r.name }} <small>{{ r.sku }}</small></td><td [class.low-stock]="belowMinimum(r)">{{ r.quantity | number:'1.0-4' }} {{ r.unit }} @if (belowMinimum(r)) { <strong> · {{ t('Low stock', 'مخزون منخفض') }}</strong> }</td><td>{{ r.minimum_quantity | number:'1.0-4' }}</td></tr> }</tbody> }
      @if (mode === 'movements') { <thead><tr><th>{{ t('Date', 'التاريخ') }}</th><th>{{ t('Document', 'المستند') }}</th><th>{{ t('Warehouse / product', 'المستودع / المنتج') }}</th><th>{{ t('Change', 'التغيير') }}</th><th>{{ t('Balance after', 'الرصيد بعد') }}</th></tr></thead><tbody>@for (r of movements(); track r.id) { <tr><td>{{ r.created_at | date:'short' }}</td><td><button (click)="open(r.document_id)">{{ r.number }}</button><small>{{ label(r.reason) }}</small></td><td>{{ r.warehouse_name }} · {{ r.name }}</td><td>{{ r.quantity_delta | number:'1.0-4' }}</td><td>{{ r.quantity_after | number:'1.0-4' }}</td></tr> }</tbody> }
      @if (mode === 'documents') { <thead><tr><th>{{ t('Document', 'المستند') }}</th><th>{{ t('Type', 'النوع') }}</th><th>{{ t('Status', 'الحالة') }}</th><th>{{ t('Date', 'التاريخ') }}</th><th>{{ t('Supplier / warehouse', 'المورد / المستودع') }}</th></tr></thead><tbody>@for (d of documents(); track d.id) { <tr><td><button (click)="open(d.id)">{{ d.number }}</button></td><td>{{ label(d.kind) }}</td><td>{{ label(d.status) }}</td><td>{{ d.document_date }}</td><td>{{ d.supplier?.name || d.warehouse_name || '—' }}</td></tr> }</tbody> }
      @if (mode === 'products') { <thead><tr><th>{{ t('Product', 'المنتج') }}</th><th>{{ t('Unit', 'الوحدة') }}</th><th>{{ t('Minimum', 'الحد الأدنى') }}</th><th>{{ t('Identifiers', 'الرموز') }}</th><th></th></tr></thead><tbody>@for (p of products(); track p.id) { <tr><td>{{ p.name }} <small>{{ p.sku }}</small></td><td>{{ p.unit_id ? p.unit : t('Setup required', 'يلزم الإعداد') }}</td><td>{{ p.minimum_quantity }}</td><td>@for (c of p.identifiers; track c.value) { <small>{{ c.type  | translate }}: {{ c.value }}</small> }</td><td><button (click)="editProduct(p)">{{ t('Configure', 'إعداد') }}</button></td></tr> }</tbody> }
      @if (isMaster()) { <thead><tr><th>{{ t('Code', 'الرمز') }}</th><th>{{ t('Name', 'الاسم') }}</th><th>{{ t('Status', 'الحالة') }}</th><th></th></tr></thead><tbody>@for (r of masters(); track r.id) { <tr><td>{{ r.code }}</td><td>{{ r.name }}</td><td>{{ label(r.status) }}</td><td><button (click)="editMaster(r)">{{ t('Edit', 'تعديل') }}</button></td></tr> }</tbody> }
    </table>
    @if (!loading() && total() === 0) { <p class="inventory-empty">{{ t('No records found. Start with units, warehouses, suppliers and product setup.', 'لا توجد سجلات. ابدأ بإعداد الوحدات والمستودعات والموردين والمنتجات.') }}</p> }
    </div>
    <div class="inventory-actions"><button (click)="load(page()-1)" [disabled]="page() <= 1 || loading()">{{ t('Previous', 'السابق') }}</button><span>{{ page() }} / {{ lastPage() }} · {{ total() }} {{ t('records', 'سجل') }}</span><button (click)="load(page()+1)" [disabled]="page() >= lastPage() || loading()">{{ t('Next', 'التالي') }}</button></div>
  `,
  styles: [`
    .inventory-tabs,.inventory-actions,.inventory-filters{display:flex;gap:.65rem;flex-wrap:wrap;align-items:center;margin-block:1rem}
    .inventory-fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:1rem;margin-block:1rem}
    label{display:flex;flex-direction:column;gap:.35rem} .check-label{flex-direction:row;align-items:center}
    .inventory-form{margin-block:1.25rem} .inventory-form button{margin-inline-end:.5rem;margin-block:.4rem}
    fieldset{border:0;padding:0;min-width:0} textarea{width:100%;min-height:70px}
    td input{min-width:85px;max-width:150px} td select{min-width:220px} small{display:block;color:var(--muted,#64748b)}
    .low-stock{color:#b45309} .inventory-empty{padding:1.5rem} .table-card{overflow-x:auto}
  `],
})
export class InventoryComponent implements OnInit {
  tabs = ['balances','movements','documents','products','warehouses','suppliers','categories','units'];
  kinds = ['adjustment','stocktake','transfer','request','order','receipt'];
  mode = 'balances'; search = ''; warehouseFilter = ''; lowStock = false; kindFilter = '';
  busy = signal(false); loading = signal(false); error = signal(''); message = signal('');
  page = signal(1); lastPage = signal(1); total = signal(0);
  balances = signal<StockRow[]>([]); movements = signal<Movement[]>([]); documents = signal<Document[]>([]); products = signal<Product[]>([]); masters = signal<Master[]>([]);
  warehouses = signal<Master[]>([]); suppliers = signal<Master[]>([]); units = signal<Master[]>([]); categories = signal<Master[]>([]); stockProducts = signal<Product[]>([]); currencies = signal<string[]>([]);
  selected = signal<Document|null>(null); masterForm: Master|null = null; productForm: Product|null = null; draft: Draft|null = null; conversionId: string|null = null;
  private loadGeneration = 0;
  private defaultCurrency = 'EUR';
  constructor(private api: ApiService, public locale: LocaleService) {}
  ngOnInit() { this.refresh(); }
  t(en: string, ar: string) { return this.locale.t(en, ar); }
  label(key: string): string {
    const labels: Record<string,[string,string]> = {
      balances:['Stock balances','أرصدة المخزون'],movements:['Movement history','حركة المخزون'],documents:['Documents','المستندات'],products:['Product setup','إعداد المنتجات'],warehouses:['Warehouses','المستودعات'],suppliers:['Suppliers','الموردون'],categories:['Categories','الفئات'],units:['Units','الوحدات'],
      adjustment:['Stock adjustment','تسوية المخزون'],stocktake:['Stocktake','الجرد'],transfer:['Stock transfer','نقل المخزون'],request:['Purchase request','احتياج شراء'],order:['Purchase order','طلب شراء'],receipt:['Goods receipt','استلام بضاعة'],
      active:['Active','نشط'],inactive:['Inactive','غير نشط'],draft:['Draft','مسودة'],submitted:['Submitted','مقدم'],approved:['Approved','معتمد'],rejected:['Rejected','مرفوض'],converted:['Converted','تم التحويل'],ordered:['Ordered','تم الطلب'],partially_received:['Partially received','مستلم جزئياً'],received:['Received','مستلم'],posted:['Posted','مرحل'],cancelled:['Cancelled','ملغى'],
    }; const value = labels[key]; return value ? this.t(...value) : key;
  }
  actionLabel(state: string) { const labels: Record<string,[string,string]> = {posted:['Post to stock','ترحيل للمخزون'],ordered:['Confirm order','تأكيد الطلب'],submitted:['Submit for approval','إرسال للاعتماد'],approved:['Approve','اعتماد'],rejected:['Reject','رفض'],cancelled:['Cancel document','إلغاء المستند']}; return labels[state] ? this.t(...labels[state]) : this.label(state); }
  isMaster() { return ['warehouses','suppliers','categories','units'].includes(this.mode); }
  belowMinimum(r: StockRow) { return Number(r.quantity) < Number(r.minimum_quantity); }
  stockKind() { return !!this.draft && ['adjustment','stocktake','transfer','receipt'].includes(this.draft.kind); }
  switchTab(mode: string) { this.mode=mode; this.search=''; this.masterForm=null; this.productForm=null; this.draft=null; this.selected.set(null); this.message.set(''); this.load(1); }
  refresh() { this.load(this.page()); this.loadReferences(); }
  load(page: number) {
    const generation=++this.loadGeneration; const mode=this.mode;
    this.loading.set(true); this.error.set('');
    const params=new URLSearchParams({page:String(page),search:this.search});
    if (this.warehouseFilter) params.set('warehouse_id',this.warehouseFilter);
    if (this.lowStock) params.set('low_stock','1');
    if (this.kindFilter) params.set('kind',this.kindFilter);
    this.api.get<Page<unknown>>('/inventory/'+mode+'?'+params).subscribe({next: result => {
      if (generation!==this.loadGeneration) return;
      this.page.set(result.meta.current_page); this.lastPage.set(result.meta.last_page); this.total.set(result.meta.total);
      if(mode==='balances') this.balances.set(result.data as StockRow[]);
      else if(mode==='movements') this.movements.set(result.data as Movement[]);
      else if(mode==='documents') this.documents.set(result.data as Document[]);
      else if(mode==='products') this.products.set(result.data as Product[]);
      else this.masters.set(result.data as Master[]);
      this.loading.set(false);
    },error:e=>{if(generation===this.loadGeneration){this.loading.set(false);this.fail(e);}}});
  }
  private all<T>(path: string, done:(rows:T[])=>void, page=1, accumulated:T[]=[]) {
    this.api.get<Page<T>>('/inventory/'+path+'?per_page=100&page='+page).subscribe({next:r=>{ const rows=[...accumulated,...r.data]; if(page<r.meta.last_page) this.all(path,done,page+1,rows); else done(rows); },error:e=>this.fail(e)});
  }
  loadReferences() {
    this.all<Master>('warehouses',rows=>this.warehouses.set(rows.filter(r=>r.status==='active')));
    this.all<Master>('suppliers',rows=>this.suppliers.set(rows.filter(r=>r.status==='active')));
    this.all<Master>('categories',rows=>this.categories.set(rows.filter(r=>r.status==='active')));
    this.all<Master>('units',rows=>this.units.set(rows.filter(r=>r.status==='active')));
    this.all<Product>('products',rows=>this.stockProducts.set(rows.filter(r=>r.status==='active' && !!r.unit_id)));
    this.api.get<{data:{currencies:{code:string}[];defaults?:{currency_code:string}}}>('/reference-data').subscribe({next:r=>{this.currencies.set(r.data.currencies.map(c=>c.code));this.defaultCurrency=r.data.defaults?.currency_code||'EUR';},error:e=>this.fail(e)});
  }
  editMaster(row?: Master) { this.masterForm=row ? {...row} : {code:'',name:'',status:'active',address:'',email:'',phone:''}; }
  saveMaster() {
    if(this.busy() || !this.masterForm) return;
    const row=this.masterForm; const path='/inventory/'+this.mode; this.busy.set(true); this.error.set('');
    const request=row.id ? this.api.put(path+'/'+row.id,row) : this.api.post(path,row);
    request.pipe(finalize(()=>this.busy.set(false))).subscribe({next:()=>{this.masterForm=null;this.saved();this.refresh();},error:e=>this.fail(e)});
  }
  editProduct(p: Product) { this.productForm=structuredClone(p); }
  saveProduct() {
    if(this.busy() || !this.productForm) return;
    const p=this.productForm; this.busy.set(true); this.error.set('');
    this.api.put('/inventory/products/'+p.id,{unit_id:p.unit_id,category_id:p.category_id,minimum_quantity:String(p.minimum_quantity),identifiers:p.identifiers}).pipe(finalize(()=>this.busy.set(false))).subscribe({next:()=>{this.productForm=null;this.saved();this.refresh();},error:e=>this.fail(e)});
  }
  emptyLine(): Line { return {catalog_item_id:'',quantity:'1',unit_price:'0',discount_percent:'0',tax_percent:'0'}; }
  newDocument() {
    this.conversionId=null; this.error.set(''); this.message.set('');
    const now=new Date(); const date=[now.getFullYear(),String(now.getMonth()+1).padStart(2,'0'),String(now.getDate()).padStart(2,'0')].join('-');
    this.draft={kind:'adjustment',warehouse_id:null,destination_id:null,supplier_id:null,source_id:null,currency_code:this.currencies().includes(this.defaultCurrency)?this.defaultCurrency:this.currencies()[0]||null,document_date:date,notes:'',lines:[this.emptyLine()],idempotency_key:crypto.randomUUID()};
  }
  changeKind() { if(this.draft){this.draft.idempotency_key=crypto.randomUUID();this.draft.source_id=null;} }
  saveDocument() {
    if(this.busy() || !this.draft) return;
    this.busy.set(true); this.error.set('');
    const payload={...this.draft,lines:this.draft.lines.map(l=>({catalog_item_id:l.catalog_item_id,quantity:String(l.quantity),unit_price:String(l.unit_price),discount_percent:String(l.discount_percent),tax_percent:String(l.tax_percent)}))};
    const path=this.conversionId?'/inventory/documents/'+this.conversionId+'/convert':'/inventory/documents';
    this.api.post<{data:Document}>(path,payload).pipe(finalize(()=>this.busy.set(false))).subscribe({next:r=>{this.draft=null;this.conversionId=null;this.selected.set(r.data);this.saved();this.load(1);},error:e=>this.fail(e)});
  }
  open(id: string) { this.api.get<{data:Document}>('/inventory/documents/'+id).subscribe({next:r=>this.selected.set(r.data),error:e=>this.fail(e)}); }
  transition(d: Document,status:string) {
    if(this.busy()) return;
    this.busy.set(true);this.error.set('');
    this.api.post<{data:Document}>('/inventory/documents/'+d.id+'/status',{status,version:d.version}).pipe(finalize(()=>this.busy.set(false))).subscribe({next:r=>{this.selected.set(r.data);this.saved();this.load(this.page());},error:e=>{this.fail(e);if(e.status===409)this.open(d.id);}});
  }
  fromRequest(d: Document) { this.newDocument(); this.conversionId=d.id; this.draft!.kind='order'; this.draft!.lines=d.lines.map(l=>({...this.emptyLine(),catalog_item_id:l.catalog_item_id,quantity:l.quantity})); }
  receive(d: Document) {
    this.newDocument();this.draft!.kind='receipt';this.draft!.source_id=d.id;
    this.draft!.lines=d.lines.filter(l=>Number(l.quantity)>Number(l.received_quantity)).map(l=>({...this.emptyLine(),catalog_item_id:l.catalog_item_id,quantity:(Number(l.quantity)-Number(l.received_quantity)).toFixed(4)}));
  }
  private saved() { this.message.set(this.t('Saved successfully.','تم الحفظ بنجاح.')); }
  private fail(e: HttpErrorResponse) { const details=e.error?.errors?Object.values(e.error.errors).flat().join(' '):'';this.error.set(details || e.error?.message || this.t('Request failed. Check your connection, module activation and permissions.','تعذر الطلب. تحقق من الاتصال وتفعيل الوحدة والصلاحيات.')); }
}
