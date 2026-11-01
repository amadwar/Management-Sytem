import { ChangeDetectionStrategy, Component, OnInit, computed, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { HttpErrorResponse } from '@angular/common/http';
import { Observable, finalize } from 'rxjs';
import { ApiService } from '../../core/api/api.service';
import { LocaleService } from '../../core/i18n/locale.service';

interface Account { id: string; code: string; name: string; type: string; currency_code: string; currency_precision: number; is_cash: boolean; is_active: boolean; }
interface AccountResponse { data: Account[]; closed_through: string | null; capabilities: Record<string, boolean>; }
interface DraftLine { account_id: string; debit: string; credit: string; }
interface EntryLine extends DraftLine { id: string; account_name: string; account_code: string; is_cash: boolean; reconciled_at: string | null; statement_reference: string | null; }
interface Draft { idempotency_key: string; kind: string; entry_date: string; currency_code: string; description: string; reference: string; lines: DraftLine[]; }
interface Entry extends Omit<Draft, 'lines'> { id: string; number: string; status: string; reversal_id: string | null; is_reversal: boolean; lines: EntryLine[]; }
interface Page<T> { data: T[]; meta: { current_page: number; last_page: number; total: number }; }
interface Payment { id: string; amount: string; paid_at: string; method: string; reference: string; booking_status: string; }
interface Source { id: string; number: string; customer: string; issue_date: string; due_date: string | null; total: string; balance: string; overdue: boolean; booking_status: string; payments: Payment[]; }
interface ReportRow { id: string; code: string; name: string; type: string; opening: string; debit: string; credit: string; closing: string; }
interface Report { currency_code: string; from: string; to: string; accounts: ReportRow[]; debit: string; credit: string; balanced: boolean; revenue: string; expenses: string; profit: string; cash_balance: string; }
interface LedgerLine { id: string; entry_id: string; number: string; entry_date: string; description: string; debit: string; credit: string; reconciled_at: string | null; statement_reference: string | null; can_reconcile: boolean; }

@Component({
  selector: 'app-finance',
  imports: [FormsModule],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page-head"><div><p class="eyebrow">MDR · {{ t('Finance', 'المالية', 'Finanzen') }}</p>
      <h1>{{ t('Your financial workspace', 'مساحة الإدارة المالية', 'Ihr Finanzbereich') }}</h1>
      <p>{{ t('Track income, expenses and collections. Every posted entry stays traceable.', 'تابع الإيرادات والمصروفات والتحصيلات مع سجل واضح لكل قيد مرحّل.', 'Einnahmen, Ausgaben und Zahlungseingänge mit nachvollziehbaren Buchungen.') }}</p></div>
      <button (click)="refresh()" [disabled]="busy() || loading()">{{ t('Refresh', 'تحديث', 'Aktualisieren') }}</button></div>
    <nav class="inventory-tabs" [attr.aria-label]="t('Finance sections', 'أقسام المالية', 'Finanzbereiche')">
      @for (tab of tabs; track tab) { <button [class.primary]="mode === tab" [attr.aria-pressed]="mode === tab" (click)="switchTab(tab)" [disabled]="busy()">{{ label(tab) }}</button> }
    </nav>
    @if (error()) { <div class="error" role="alert">{{ error() }}</div> }
    @if (message()) { <div class="success" role="status">{{ message() }}</div> }
    @if (loading()) { <p role="status">{{ t('Loading…', 'جار التحميل…', 'Wird geladen…') }}</p> }
    <form class="finance-filters" (ngSubmit)="applyFilters()">
      <label>{{ t('Currency', 'العملة', 'Währung') }}<select name="currency" [(ngModel)]="currency" [disabled]="busy() || creating()" (ngModelChange)="changeCurrency()">@for (c of currencies(); track c) { <option [value]="c">{{ c }}</option> }</select></label>
      @if (mode === 'overview' || mode === 'ledger') {
        <label>{{ t('From', 'من', 'Von') }}<input type="date" name="from" [(ngModel)]="from" required /></label>
        <label>{{ t('Through', 'حتى', 'Bis') }}<input type="date" name="to" [(ngModel)]="to" required /></label>
      }
      @if (mode === 'entries' || mode === 'sources') { <label>{{ t('Search', 'بحث', 'Suchen') }}<input name="search" [(ngModel)]="search" /></label> }
      @if (mode === 'entries') { <label>{{ t('Status', 'الحالة', 'Status') }}<select name="status" [(ngModel)]="status"><option value="">{{ t('All', 'الكل', 'Alle') }}</option>@for (s of ['draft','posted','cancelled']; track s) { <option [value]="s">{{ label(s) }}</option> }</select></label> }
      @if (mode === 'ledger') {
        <label>{{ t('Account', 'الحساب', 'Konto') }}<select name="ledgerAccount" [(ngModel)]="ledgerAccount" required><option value="">—</option>@for (a of currencyAccounts(); track a.id) { <option [value]="a.id">{{ a.code }} · {{ accountName(a.name) }}</option> }</select></label>
        <label class="check-label"><input type="checkbox" name="unmatched" [(ngModel)]="unmatched" />{{ t('Unmatched only', 'غير المسوّى فقط', 'Nur nicht abgeglichen') }}</label>
      }
      <button [disabled]="loading() || busy()">{{ t('Apply', 'تطبيق', 'Anwenden') }}</button>
    </form>
    @if (!loading() && ready() && currencyAccounts().length === 0) {
      <section class="card"><h2>{{ t('Start with your accounts', 'ابدأ بإعداد الحسابات', 'Konten einrichten') }}</h2>
        <p>{{ t('Create a starter chart for this currency, then record opening balances with a balanced journal entry.', 'أنشئ حسابات البداية لهذه العملة، ثم أدخل الأرصدة الافتتاحية بقيد متوازن.', 'Konten für diese Währung anlegen und Anfangsbestände mit einer ausgeglichenen Buchung erfassen.') }}</p>
        @if (can('manage')) { <button class="primary" (click)="setup()" [disabled]="busy()">{{ t('Initialize accounts', 'إنشاء الحسابات', 'Konten anlegen') }} · {{ currency }}</button> }
      </section>
    }
    @if (mode === 'overview' && report(); as r) {
      <div class="finance-metrics">
        <article class="card"><p>{{ t('Revenue in period', 'إيرادات الفترة', 'Erlöse im Zeitraum') }}</p><strong><bdi dir="ltr">{{ money(r.revenue) }}</bdi> {{ r.currency_code }}</strong></article>
        <article class="card"><p>{{ t('Expenses in period', 'مصروفات الفترة', 'Ausgaben im Zeitraum') }}</p><strong><bdi dir="ltr">{{ money(r.expenses) }}</bdi> {{ r.currency_code }}</strong></article>
        <article class="card"><p>{{ t('Operating result', 'نتيجة الفترة', 'Betriebsergebnis') }}</p><strong><bdi dir="ltr">{{ money(r.profit) }}</bdi> {{ r.currency_code }}</strong></article>
        <article class="card"><p>{{ t('Cash & bank at end', 'الصندوق والبنك بنهاية الفترة', 'Kasse und Bank zum Stichtag') }}</p><strong><bdi dir="ltr">{{ money(r.cash_balance) }}</bdi> {{ r.currency_code }}</strong></article>
      </div>
      <section class="card"><div class="page-head"><div><h2>{{ t('Trial balance', 'ميزان المراجعة', 'Saldenübersicht') }}</h2><p>{{ t('Balances are debit minus credit. Drafts are excluded; reversals remain visible.', 'الأرصدة: مدين ناقص دائن. المسودات مستبعدة والقيود العكسية محفوظة.', 'Salden: Soll minus Haben. Entwürfe sind ausgeschlossen; Stornos bleiben nachvollziehbar.') }}</p></div><button (click)="exportReport()" [disabled]="busy()">{{ t('Export CSV', 'تصدير CSV', 'CSV exportieren') }}</button></div>
        <div class="table-wrap"><table><thead><tr><th>{{ t('Account', 'الحساب', 'Konto') }}</th><th>{{ t('Opening', 'افتتاحي', 'Anfang') }}</th><th>{{ t('Debit', 'مدين', 'Soll') }}</th><th>{{ t('Credit', 'دائن', 'Haben') }}</th><th>{{ t('Closing', 'ختامي', 'Ende') }}</th></tr></thead><tbody>
        @for (a of r.accounts; track a.id) { <tr><td><button class="finance-link" (click)="openLedger(a.id)">{{ a.code }} · {{ accountName(a.name) }}</button></td><td><bdi dir="ltr">{{ money(a.opening) }}</bdi></td><td><bdi dir="ltr">{{ money(a.debit) }}</bdi></td><td><bdi dir="ltr">{{ money(a.credit) }}</bdi></td><td><bdi dir="ltr">{{ money(a.closing) }}</bdi></td></tr> }
        </tbody><tfoot><tr><th>{{ t('Total movement', 'إجمالي الحركة', 'Gesamtbewegung') }}</th><td></td><th><bdi dir="ltr">{{ money(r.debit) }}</bdi></th><th><bdi dir="ltr">{{ money(r.credit) }}</bdi></th><td>{{ r.balanced ? t('Balanced', 'متوازن', 'Ausgeglichen') : t('Check balance', 'راجع التوازن', 'Saldo prüfen') }}</td></tr></tfoot></table></div>
      </section>
    }
    @if (mode === 'entries') {
      <div class="page-head"><h2>{{ label('entries') }}</h2>@if (can('manage')) { <div class="form-actions"><button class="primary" (click)="newDraft('expense')" [disabled]="busy() || !currencyAccounts().length">{{ t('Record expense', 'تسجيل مصروف', 'Ausgabe erfassen') }}</button><button (click)="newDraft()" [disabled]="busy() || !currencyAccounts().length">{{ t('New journal entry', 'قيد يومية جديد', 'Neue Journalbuchung') }}</button></div> }</div>
      @if (creating()) {
        <form class="card finance-editor" (ngSubmit)="saveDraft()" #entryForm="ngForm">
          <h2>{{ t('New draft', 'مسودة قيد جديدة', 'Neuer Entwurf') }} · {{ currency }}</h2>
          <div class="finance-filters"><label>{{ t('Kind', 'النوع', 'Art') }}<select name="kind" [(ngModel)]="draft.kind" (ngModelChange)="changeDraftKind()">@for (k of ['journal','income','expense','commission','opening']; track k) { <option [value]="k">{{ label(k) }}</option> }</select></label>
          <label>{{ t('Date', 'التاريخ', 'Datum') }}<input type="date" name="date" [(ngModel)]="draft.entry_date" [max]="today" required /></label>
          <label>{{ t('Reference', 'المرجع', 'Referenz') }}<input name="reference" [(ngModel)]="draft.reference" maxlength="255" /></label></div>
          <label>{{ t('Description / reason', 'الوصف / السبب', 'Beschreibung / Grund') }}<input name="description" [(ngModel)]="draft.description" required maxlength="500" /></label>
          @if (isQuick()) {
            <div class="finance-filters"><label>{{ t('Amount', 'المبلغ', 'Betrag') }}<input name="quickAmount" [(ngModel)]="quickAmount" inputmode="decimal" pattern="[0-9]+([.][0-9]{1,4})?" required /></label>
              <label>{{ t('Category account', 'حساب التصنيف', 'Kategorie-Konto') }}<select name="quickCategory" [(ngModel)]="quickCategory" required><option value="">—</option>@for (a of categoryAccounts(); track a.id) { <option [value]="a.id">{{ a.code }} · {{ accountName(a.name) }}</option> }</select></label>
              <label>{{ t('Cash, bank or payable account', 'حساب الصندوق أو البنك أو الذمم الدائنة', 'Kasse, Bank oder Verbindlichkeiten') }}<select name="quickSettlement" [(ngModel)]="quickSettlement" required><option value="">—</option>@for (a of settlementAccounts(); track a.id) { <option [value]="a.id">{{ a.code }} · {{ accountName(a.name) }}</option> }</select></label>
            </div><p>{{ t('This simple entry records the full amount without a tax split. For separate tax amounts, select Journal.', 'القيد المبسط يسجل كامل المبلغ دون فصل الضريبة. لفصل مبالغ الضريبة اختر قيدًا عامًا.', 'Die einfache Buchung erfasst den Gesamtbetrag ohne Steueraufteilung. Für separate Steuerbeträge Allgemeine Buchung wählen.') }}</p>
          } @else {
          <p>{{ t('Debit the expense or asset; credit the cash, bank or payable account. Use opening equity for opening balances.', 'حمّل المصروف أو الأصل في المدين، والصندوق أو البنك أو الذمم الدائنة في الدائن. استخدم رأس المال الافتتاحي للأرصدة الافتتاحية.', 'Aufwand oder Vermögen im Soll, Kasse, Bank oder Verbindlichkeiten im Haben. Für Anfangsbestände das Anfangskapital verwenden.') }}</p>
          @for (line of draft.lines; track $index; let i = $index) {
            <div class="finance-lines"><label>{{ t('Account', 'الحساب', 'Konto') }} {{ i + 1 }}<select [name]="'account'+i" [(ngModel)]="line.account_id" required><option value="">—</option>@for (a of activeAccounts(); track a.id) { <option [value]="a.id">{{ a.code }} · {{ accountName(a.name) }}</option> }</select></label>
            <label>{{ t('Debit', 'مدين', 'Soll') }}<input [name]="'debit'+i" [(ngModel)]="line.debit" inputmode="decimal" pattern="[0-9]+([.][0-9]{1,4})?" required /></label>
            <label>{{ t('Credit', 'دائن', 'Haben') }}<input [name]="'credit'+i" [(ngModel)]="line.credit" inputmode="decimal" pattern="[0-9]+([.][0-9]{1,4})?" required /></label>
            <button type="button" (click)="draft.lines.splice(i, 1)" [disabled]="draft.lines.length <= 2 || busy()" [attr.aria-label]="t('Remove line', 'حذف السطر', 'Zeile entfernen') + ' ' + (i + 1)">×</button></div>
          }
          }
          <div class="form-actions">@if (!isQuick()) { <button type="button" (click)="addLine()" [disabled]="busy() || draft.lines.length >= 100">{{ t('Add line', 'إضافة سطر', 'Zeile hinzufügen') }}</button> }
          <button class="primary" [disabled]="busy() || entryForm.invalid">{{ t('Save draft', 'حفظ المسودة', 'Entwurf speichern') }}</button><button type="button" (click)="creating.set(false)" [disabled]="busy()">{{ t('Cancel', 'إلغاء', 'Abbrechen') }}</button></div>
        </form>
      }
      <div class="table-wrap card"><table><thead><tr><th>{{ t('Entry', 'القيد', 'Buchung') }}</th><th>{{ t('Date', 'التاريخ', 'Datum') }}</th><th>{{ t('Description', 'الوصف', 'Beschreibung') }}</th><th>{{ t('Status', 'الحالة', 'Status') }}</th><th></th></tr></thead><tbody>
        @for (e of entries(); track e.id) { <tr><td>{{ e.number }}<small>{{ label(e.kind) }}</small></td><td>{{ e.entry_date }}</td><td>{{ e.description }}</td><td>{{ e.reversal_id ? label('reversed') : label(e.status) }}</td><td><button (click)="selectEntry(e)" [disabled]="busy()">{{ t('Details', 'التفاصيل', 'Details') }}</button></td></tr> }
        @empty { <tr><td colspan="5">{{ emptyText() }}</td></tr> }
      </tbody></table></div>
      @if (selected(); as e) {
        <section class="card finance-editor"><div class="page-head"><h2>{{ e.number }} · {{ label(e.status) }}</h2><button (click)="selected.set(null)" [disabled]="busy()">{{ t('Close', 'إغلاق', 'Schließen') }}</button></div>
          <p>{{ e.description }} · {{ e.entry_date }} · {{ e.currency_code }}</p>
          <div class="table-wrap"><table><thead><tr><th>{{ t('Account', 'الحساب', 'Konto') }}</th><th>{{ t('Debit', 'مدين', 'Soll') }}</th><th>{{ t('Credit', 'دائن', 'Haben') }}</th></tr></thead><tbody>@for (l of e.lines; track l.id) { <tr><td>{{ l.account_code }} · {{ accountName(l.account_name) }}</td><td><bdi dir="ltr">{{ money(l.debit) }}</bdi></td><td><bdi dir="ltr">{{ money(l.credit) }}</bdi></td></tr> }</tbody></table></div>
          @if (e.status === 'draft' && can('post')) { <div class="form-actions"><button class="primary" (click)="transition(e, 'posted')" [disabled]="busy()">{{ t('Post entry', 'ترحيل القيد', 'Buchung festschreiben') }}</button><button (click)="transition(e, 'cancelled')" [disabled]="busy()">{{ t('Cancel draft', 'إلغاء المسودة', 'Entwurf verwerfen') }}</button></div> }
          @if (e.status === 'posted' && !e.reversal_id && !e.is_reversal && can('post')) {
            <form class="finance-filters" (ngSubmit)="reverse(e)" #reverseForm="ngForm"><label>{{ t('Correction date', 'تاريخ التصحيح', 'Korrekturdatum') }}<input type="date" name="reverseDate" [(ngModel)]="reverseDate" [max]="today" required /></label><label>{{ t('Reason', 'السبب', 'Grund') }}<input name="reverseReason" [(ngModel)]="reverseReason" required maxlength="500" /></label><button [disabled]="busy() || reverseForm.invalid">{{ t('Create reversal', 'إنشاء قيد عكسي', 'Stornobuchung anlegen') }}</button></form>
          }
        </section>
      }
    }
    @if (mode === 'sources') {
      <section class="card"><h2>{{ t('Invoices & collections', 'الفواتير والتحصيلات', 'Rechnungen und Zahlungseingänge') }}</h2>
        <p>{{ t('Book the issued invoice first, then its recorded payments. This does not create or transfer money.', 'رحّل الفاتورة الصادرة أولًا ثم دفعاتها المسجلة. هذه عملية تسجيل محاسبي ولا تنشئ أو تحوّل أموالًا.', 'Zuerst die ausgestellte Rechnung, dann die erfassten Zahlungen buchen. Dabei wird kein Geld überwiesen.') }}</p>
        <label>{{ t('Collection account', 'حساب التحصيل', 'Eingangskonto') }}<select [(ngModel)]="cashAccount" [disabled]="busy()"><option value="">—</option>@for (a of cashAccounts(); track a.id) { <option [value]="a.id">{{ a.code }} · {{ accountName(a.name) }}</option> }</select></label>
        @for (s of sources(); track s.id) {
          <article class="finance-source"><div class="page-head"><div><strong>{{ s.number }} · {{ s.customer }}</strong><p><bdi dir="ltr">{{ money(s.total) }} {{ currency }}</bdi> · {{ t('Outstanding', 'المتبقي', 'Offen') }} <bdi dir="ltr">{{ money(s.balance) }}</bdi> @if (s.overdue) { <span class="error">{{ t('Overdue', 'متأخر', 'Überfällig') }}</span> }</p><small>{{ t('Due date', 'تاريخ الاستحقاق', 'Fällig am') }}: {{ s.due_date || '—' }}</small></div>
          @if (s.booking_status === 'unbooked' && can('post')) { <button (click)="book('invoice', s.id)" [disabled]="busy() || isZero(s.total)">{{ t('Book invoice', 'ترحيل الفاتورة', 'Rechnung buchen') }}</button> } @else { <span>{{ label(s.booking_status) }}</span> }</div>
          @for (p of s.payments; track p.id) { <div class="finance-payment"><span>{{ p.paid_at }} · <bdi dir="ltr">{{ money(p.amount) }} {{ currency }}</bdi> · {{ p.reference }}</span>@if (p.booking_status === 'unbooked' && can('post')) { <button (click)="book('payment', p.id)" [disabled]="busy() || !cashAccount || s.booking_status !== 'posted'">{{ t('Book collection', 'ترحيل التحصيل', 'Zahlung buchen') }}</button> } @else { <span>{{ label(p.booking_status) }}</span> }</div> }
          </article>
        } @empty { <p>{{ emptyText() }}</p> }
      </section>
    }
    @if (mode === 'accounts') {
      <section class="card"><div class="page-head"><h2>{{ label('accounts') }} · {{ currency }}</h2>@if (can('manage')) { <button (click)="newAccount()" [disabled]="busy()">{{ t('Add account', 'إضافة حساب', 'Konto hinzufügen') }}</button> }</div>
        <div class="table-wrap"><table><thead><tr><th>{{ t('Code', 'الرمز', 'Code') }}</th><th>{{ t('Name', 'الاسم', 'Name') }}</th><th>{{ t('Type', 'النوع', 'Typ') }}</th><th>{{ t('Status', 'الحالة', 'Status') }}</th><th></th></tr></thead><tbody>@for (a of currencyAccounts(); track a.id) { <tr><td>{{ a.code }}</td><td>{{ accountName(a.name) }} @if (a.is_cash) { · {{ t('Cash / bank', 'صندوق / بنك', 'Kasse / Bank') }} }</td><td>{{ label(a.type) }}</td><td>{{ a.is_active ? label('active') : label('inactive') }}</td><td>@if (can('manage')) { <button (click)="editAccount(a)" [disabled]="busy()">{{ t('Edit', 'تعديل', 'Bearbeiten') }}</button> }</td></tr> }</tbody></table></div>
      </section>
      @if (accountEdit(); as a) {
        <form class="card finance-editor" (ngSubmit)="saveAccount()" #accountForm="ngForm"><h2>{{ t('Account details', 'بيانات الحساب', 'Kontodaten') }}</h2>
          <div class="finance-filters"><label>{{ t('Code', 'الرمز', 'Code') }}<input name="accountCode" [(ngModel)]="a.code" required maxlength="30" pattern="[A-Za-z0-9_-]+" /></label><label>{{ t('Name', 'الاسم', 'Name') }}<input name="accountName" [(ngModel)]="a.name" required maxlength="255" /></label><label>{{ t('Type', 'النوع', 'Typ') }}<select name="accountType" [(ngModel)]="a.type">@for (k of ['asset','liability','equity','revenue','expense']; track k) { <option [value]="k">{{ label(k) }}</option> }</select></label></div>
          <label class="check-label"><input type="checkbox" name="isCash" [(ngModel)]="a.is_cash" />{{ t('Cash or bank account', 'حساب صندوق أو بنك', 'Kassen- oder Bankkonto') }}</label><label class="check-label"><input type="checkbox" name="isActive" [(ngModel)]="a.is_active" />{{ label('active') }}</label>
          <div class="form-actions"><button class="primary" [disabled]="busy() || accountForm.invalid">{{ t('Save', 'حفظ', 'Speichern') }}</button><button type="button" (click)="accountEdit.set(null)" [disabled]="busy()">{{ t('Cancel', 'إلغاء', 'Abbrechen') }}</button></div>
        </form>
      }
    }
    @if (mode === 'ledger') {
      <section class="card"><h2>{{ t('Account statement & matching', 'كشف الحساب والتسوية', 'Kontoblatt und Abgleich') }}</h2><p>{{ t('Opening balance', 'الرصيد الافتتاحي', 'Anfangssaldo') }}: {{ money(opening()) }} {{ currency }}</p>
        <div class="table-wrap"><table><thead><tr><th>{{ t('Entry', 'القيد', 'Buchung') }}</th><th>{{ t('Debit', 'مدين', 'Soll') }}</th><th>{{ t('Credit', 'دائن', 'Haben') }}</th><th>{{ t('Statement matching', 'مطابقة الكشف', 'Kontoauszugsabgleich') }}</th></tr></thead><tbody>@for (l of ledger(); track l.id) { <tr><td>{{ l.number }}<small>{{ l.entry_date }} · {{ l.description }}</small></td><td><bdi dir="ltr">{{ money(l.debit) }}</bdi></td><td><bdi dir="ltr">{{ money(l.credit) }}</bdi></td><td>@if (l.reconciled_at) { <span>{{ l.reconciled_at }} · {{ l.statement_reference }}</span>@if (can('reconcile')) { <button (click)="unmatch(l)" [disabled]="busy()">{{ t('Unmatch', 'إلغاء المطابقة', 'Abgleich aufheben') }}</button> } } @else if (l.can_reconcile && can('reconcile')) { <button (click)="matchLine.set(l); matchReference = ''; matchDate = today" [disabled]="busy()">{{ t('Match statement', 'مطابقة مع الكشف', 'Auszug abgleichen') }}</button> } @else { — }</td></tr> } @empty { <tr><td colspan="4">{{ emptyText() }}</td></tr> }</tbody></table></div>
      </section>
      @if (matchLine(); as line) { <form class="card finance-filters" (ngSubmit)="match(line)" #matchForm="ngForm"><h3>{{ line.number }}</h3><label>{{ t('Statement date', 'تاريخ الكشف', 'Auszugsdatum') }}<input type="date" name="matchDate" [(ngModel)]="matchDate" [max]="today" required /></label><label>{{ t('Statement reference', 'مرجع كشف الحساب', 'Auszugsreferenz') }}<input name="matchReference" [(ngModel)]="matchReference" required maxlength="255" /></label><button class="primary" [disabled]="busy() || matchForm.invalid">{{ t('Confirm match', 'تأكيد المطابقة', 'Abgleich bestätigen') }}</button><button type="button" (click)="matchLine.set(null)" [disabled]="busy()">{{ t('Cancel', 'إلغاء', 'Abbrechen') }}</button></form> }
    }
    @if (mode === 'period') {
      <section class="card finance-editor"><h2>{{ t('Close a financial period', 'إقفال فترة مالية', 'Finanzzeitraum abschließen') }}</h2><p>{{ t('Closed through', 'مقفل حتى', 'Abgeschlossen bis') }}: {{ closedThrough() || '—' }}</p>
      <p>{{ t('Closing prevents all new postings through this date, including older invoices and collections. Resolve drafts and book sales first. This cannot be undone.', 'الإقفال يمنع أي ترحيل جديد حتى هذا التاريخ، بما فيه الفواتير والتحصيلات القديمة. عالج المسودات ورحّل المبيعات أولًا. لا يمكن التراجع عن الإقفال.', 'Der Abschluss sperrt neue Buchungen bis zu diesem Datum, auch ältere Rechnungen und Zahlungseingänge. Zuerst Entwürfe bearbeiten und Verkäufe buchen. Dies kann nicht rückgängig gemacht werden.') }}</p>
      @if (can('close')) { <form (ngSubmit)="closePeriod()" #closeForm="ngForm"><label>{{ t('Close through date', 'تاريخ نهاية الإقفال', 'Abschließen bis') }}<input type="date" name="closeDate" [(ngModel)]="closeDate" [max]="today" required /></label><label class="check-label"><input type="checkbox" name="closeConfirmed" [(ngModel)]="closeConfirmed" required />{{ t('I understand this permanently locks the period.', 'أفهم أن هذا يقفل الفترة نهائيًا.', 'Ich verstehe, dass der Zeitraum dauerhaft gesperrt wird.') }}</label><button class="primary" [disabled]="busy() || closeForm.invalid || !closeConfirmed">{{ t('Close period', 'إقفال الفترة', 'Zeitraum abschließen') }}</button></form> }
      </section>
    }
    @if ((mode === 'entries' || mode === 'sources' || mode === 'ledger') && lastPage() > 1) { <div class="pagination"><button (click)="load(page() - 1)" [disabled]="page() <= 1 || loading() || busy()">{{ t('Previous', 'السابق', 'Zurück') }}</button><span>{{ page() }} / {{ lastPage() }} · {{ total() }}</span><button (click)="load(page() + 1)" [disabled]="page() >= lastPage() || loading() || busy()">{{ t('Next', 'التالي', 'Weiter') }}</button></div> }
  `,
})
export class FinanceComponent implements OnInit {
  readonly tabs = ['overview', 'entries', 'sources', 'accounts', 'ledger', 'period'];
  mode = 'overview';
  readonly today = this.localDate();
  from = this.today.slice(0, 4) + '-01-01'; to = this.today; currency = 'EUR'; search = ''; status = '';
  ledgerAccount = ''; cashAccount = ''; unmatched = false;
  reverseDate = this.today; reverseReason = ''; matchDate = this.today; matchReference = '';
  closeDate = ''; closeConfirmed = false;
  readonly accounts = signal<Account[]>([]); readonly currencies = signal<string[]>([]);
  readonly ready = signal(false); readonly caps = signal<Record<string, boolean>>({}); readonly closedThrough = signal<string | null>(null);
  readonly entries = signal<Entry[]>([]); readonly sources = signal<Source[]>([]); readonly ledger = signal<LedgerLine[]>([]);
  readonly report = signal<Report | null>(null); readonly opening = signal('0');
  readonly selected = signal<Entry | null>(null); readonly accountEdit = signal<Account | null>(null); readonly matchLine = signal<LedgerLine | null>(null);
  readonly creating = signal(false); readonly busy = signal(false); readonly loading = signal(false);
  readonly error = signal(''); readonly saved = signal(false);
  readonly message = computed(() => this.saved() ? this.t('Saved successfully.', 'تم الحفظ بنجاح.', 'Erfolgreich gespeichert.') : '');
  readonly page = signal(1); readonly lastPage = signal(1); readonly total = signal(0);
  draft: Draft = this.blankDraft(); private loadId = 0;
  quickAmount = ''; quickCategory = ''; quickSettlement = '';

  constructor(private api: ApiService, public locale: LocaleService) {}
  t(en: string, ar: string, de: string) { return this.locale.t(en, ar, de); }
  localDate() { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth()+1).padStart(2,'0') + '-' + String(d.getDate()).padStart(2,'0'); }
  can(action: string) { return this.caps()[action] === true; }
  currencyAccounts() { return this.accounts().filter(a => a.currency_code === this.currency); }
  activeAccounts() { return this.currencyAccounts().filter(a => a.is_active); }
  cashAccounts() { return this.activeAccounts().filter(a => a.is_cash); }
  isQuick() { return ['income','expense','commission'].includes(this.draft.kind); }
  categoryAccounts() { return this.activeAccounts().filter(a => a.type === (this.draft.kind === 'income' ? 'revenue' : 'expense')); }
  settlementAccounts() { return this.activeAccounts().filter(a => a.is_cash || (this.draft.kind !== 'income' && a.type === 'liability')); }
  accountName(name: string) { const parts = name.split(' / '); return parts.length === 3 ? parts[this.locale.locale() === 'ar' ? 1 : this.locale.locale() === 'de' ? 2 : 0] : name; }
  money(value: string) { const [whole, fraction = ''] = value.split('.'); const group = this.locale.locale() === 'de' ? '.' : ','; const point = this.locale.locale() === 'de' ? ',' : '.'; return whole.replace(/\B(?=(\d{3})+(?!\d))/g, group) + (fraction ? point + fraction.replace(/0+$/, '').padEnd(this.currencyAccounts()[0]?.currency_precision ?? 2, '0') : ''); }
  isZero(value: string) { return /^0([.]0+)?$/.test(value); }
  emptyText() { return this.loading() ? this.t('Loading…', 'جار التحميل…', 'Wird geladen…') : this.t('No records in this view.', 'لا توجد سجلات في هذا العرض.', 'Keine Einträge in dieser Ansicht.'); }
  label(key: string) {
    const labels: Record<string, [string,string,string]> = {
      voided: ['Voided','ملغاة','Storniert'],
      overview: ['Overview','الملخص','Übersicht'], entries: ['Journal','القيود اليومية','Buchungsjournal'], sources: ['Invoices & collections','الفواتير والتحصيلات','Rechnungen und Zahlungen'],
      accounts: ['Accounts','الحسابات','Konten'], ledger: ['Account statement','كشف الحساب','Kontoblatt'], period: ['Period closing','إقفال الفترات','Periodenabschluss'],
      draft: ['Draft','مسودة','Entwurf'], posted: ['Posted','مرحّل','Gebucht'], cancelled: ['Cancelled','ملغى','Verworfen'], reversed: ['Reversed','معكوس','Storniert'], unbooked: ['Unbooked','غير مرحّل','Nicht gebucht'],
      journal: ['Journal','قيد عام','Allgemeine Buchung'], income: ['Income','إيراد','Einnahme'], expense: ['Expense','مصروف','Ausgabe'], commission: ['Commission','عمولة','Provision'], opening: ['Opening balance','رصيد افتتاحي','Anfangsbestand'],
      invoice: ['Invoice','فاتورة','Rechnung'], collection: ['Collection','تحصيل','Zahlungseingang'], reversal: ['Reversal','قيد عكسي','Stornobuchung'],
      asset: ['Asset','أصل','Vermögen'], liability: ['Liability','التزام','Verbindlichkeit'], equity: ['Equity','حقوق الملكية','Eigenkapital'], revenue: ['Revenue','إيرادات','Erlöse'], active: ['Active','نشط','Aktiv'], inactive: ['Inactive','غير نشط','Inaktiv'],
    }; const pair = labels[key]; return pair ? this.t(...pair) : key;
  }
  ngOnInit() {
    this.api.get<{data:{currencies:{code:string}[];defaults?:{currency_code:string}}}>('/reference-data').subscribe({ next: r => {this.currencies.set(r.data.currencies.map(c => c.code));if(r.data.defaults?.currency_code && !this.creating()){this.currency=r.data.defaults.currency_code;this.changeCurrency();}}, error: e => this.fail(e) });
    this.refresh();
  }
  setAccounts(r: AccountResponse) { this.accounts.set(r.data); this.closedThrough.set(r.closed_through); this.caps.set(r.capabilities); this.ready.set(true); }
  refresh() {
    if (this.busy()) return;
    this.error.set('');
    this.api.get<AccountResponse>('/finance/accounts').subscribe({ next: r => { this.setAccounts(r); this.load(1); }, error: e => { this.loading.set(false); this.fail(e); } });
  }
  switchTab(tab: string) { if (this.busy()) return; this.mode = tab; this.error.set(''); this.selected.set(null); this.accountEdit.set(null); this.matchLine.set(null); this.load(1); }
  changeCurrency() { this.cashAccount = ''; this.ledgerAccount = ''; this.accountEdit.set(null); this.selected.set(null); this.report.set(null); this.matchLine.set(null); this.load(1); }
  applyFilters() { this.selected.set(null); this.report.set(null); this.load(1); }
  dateQuery() { return 'from=' + this.from + '&to=' + this.to; }
  load(page = 1) {
    const id = ++this.loadId; this.loading.set(false); this.page.set(page); this.lastPage.set(1); this.total.set(0);
    this.entries.set([]); this.sources.set([]); this.ledger.set([]); this.matchLine.set(null); this.opening.set('0');
    const query = new URLSearchParams({currency_code:this.currency, page:String(page), search:this.search, status:this.status});
    if (this.mode === 'overview' || this.mode === 'ledger') {
      if (!this.from || !this.to || this.to < this.from) { this.error.set(this.t('Choose a valid date range.', 'اختر فترة صحيحة.', 'Bitte einen gültigen Zeitraum wählen.')); return; }
    }
    if (this.mode === 'accounts' || this.mode === 'period' || (this.mode === 'ledger' && !this.ledgerAccount)) return;
    const path = this.mode === 'overview' ? '/finance/report?' + query + '&' + this.dateQuery()
      : this.mode === 'ledger' ? '/finance/accounts/' + this.ledgerAccount + '/ledger?' + this.dateQuery() + '&page=' + page + '&unmatched=' + (this.unmatched ? '1' : '0')
      : '/finance/' + this.mode + '?' + query;
    this.loading.set(true);
    this.api.get<unknown>(path).subscribe({ next: raw => {
      if (id !== this.loadId) return;
      this.loading.set(false);
      if (this.mode === 'overview') { this.report.set((raw as {data:Report}).data); return; }
      const r = raw as Page<never> & {opening?:string}; this.page.set(r.meta.current_page); this.lastPage.set(r.meta.last_page); this.total.set(r.meta.total);
      if (this.mode === 'entries') this.entries.set((raw as Page<Entry>).data);
      if (this.mode === 'sources') this.sources.set((raw as Page<Source>).data);
      if (this.mode === 'ledger') { this.ledger.set((raw as Page<LedgerLine>).data); this.opening.set(r.opening ?? '0'); }
    }, error: e => { if (id === this.loadId) { this.loading.set(false); this.fail(e); } } });
  }
  mutate<T>(request: Observable<T>, done?: (r:T) => void) {
    if (this.busy()) return; this.busy.set(true); this.error.set(''); this.saved.set(false);
    request.pipe(finalize(() => this.busy.set(false))).subscribe({ next: r => { done?.(r); this.saved.set(true); this.load(1); }, error: e => this.fail(e) });
  }
  setup() { this.mutate(this.api.post<AccountResponse>('/finance/setup', {currency_code:this.currency}), r => this.setAccounts(r)); }
  blankDraft(): Draft { return {idempotency_key:crypto.randomUUID(),kind:'journal',entry_date:this.today,currency_code:this.currency,description:'',reference:'',lines:[{account_id:'',debit:'0',credit:'0'},{account_id:'',debit:'0',credit:'0'}]}; }
  newDraft(kind = 'journal') { this.draft = this.blankDraft(); this.draft.kind = kind; this.quickAmount = ''; this.quickCategory = this.activeAccounts().find(a => a.code === (kind === 'commission' ? '5100' : kind === 'income' ? '4000' : '5000'))?.id ?? ''; this.quickSettlement = ''; this.creating.set(true); }
  changeDraftKind() { this.quickCategory = this.activeAccounts().find(a => a.code === (this.draft.kind === 'commission' ? '5100' : this.draft.kind === 'income' ? '4000' : '5000'))?.id ?? ''; this.quickSettlement = ''; }
  addLine() { this.draft.lines.push({account_id:'',debit:'0',credit:'0'}); }
  saveDraft() {
    let payload = this.draft;
    if (this.isQuick()) {
      if (!this.categoryAccounts().some(a=>a.id === this.quickCategory) || !this.settlementAccounts().some(a=>a.id === this.quickSettlement)) { this.error.set(this.t('Choose valid category and settlement accounts.', 'اختر حسابات تصنيف وتسوية صحيحة.', 'Gültige Kategorie- und Zahlungskonten wählen.')); return; }
      const debit = this.draft.kind === 'income' ? this.quickSettlement : this.quickCategory;
      const credit = this.draft.kind === 'income' ? this.quickCategory : this.quickSettlement;
      payload = {...this.draft, lines:[{account_id:debit,debit:this.quickAmount,credit:'0'},{account_id:credit,debit:'0',credit:this.quickAmount}]};
    }
    this.mutate(this.api.post<{data:Entry}>('/finance/entries', payload), () => { this.creating.set(false); this.draft = this.blankDraft(); });
  }
  selectEntry(e: Entry) { this.selected.set(e); this.reverseDate = this.today; this.reverseReason = ''; }
  transition(e: Entry, status: string) { this.mutate(this.api.post<{data:Entry}>('/finance/entries/' + e.id + '/status', {status}), r => this.selected.set(r.data)); }
  reverse(e: Entry) { this.mutate(this.api.post<{data:Entry}>('/finance/entries/' + e.id + '/reverse', {entry_date:this.reverseDate,description:this.reverseReason}), () => this.selected.set(null)); }
  book(kind: string, id: string) { this.mutate(this.api.post('/finance/sources/' + kind + '/' + id, kind === 'payment' ? {cash_account_id:this.cashAccount} : {})); }
  newAccount() { this.accountEdit.set({id:'',code:'',name:'',type:'asset',currency_code:this.currency,currency_precision:2,is_cash:false,is_active:true}); }
  editAccount(a: Account) { this.accountEdit.set({...a}); }
  saveAccount() { const a = this.accountEdit(); if (!a) return; this.mutate(a.id ? this.api.put<AccountResponse>('/finance/accounts/' + a.id,a) : this.api.post<AccountResponse>('/finance/accounts',a), r => {this.setAccounts(r);this.accountEdit.set(null);}); }
  openLedger(id: string) { this.ledgerAccount = id; this.switchTab('ledger'); }
  match(l: LedgerLine) { this.mutate(this.api.put('/finance/lines/' + l.id + '/reconciliation',{reconciled_at:this.matchDate,statement_reference:this.matchReference}), () => this.matchLine.set(null)); }
  unmatch(l: LedgerLine) { this.mutate(this.api.put('/finance/lines/' + l.id + '/reconciliation',{reconciled_at:null})); }
  closePeriod() { if (!this.closeConfirmed) return; this.mutate(this.api.post<{data:{closed_through:string}}>('/finance/period/close',{closed_through:this.closeDate}), r => {this.closedThrough.set(r.data.closed_through);this.closeConfirmed=false;}); }
  exportReport() {
    const r = this.report(); if (!r || this.busy()) return; this.busy.set(true);
    this.api.download('/finance/report?currency_code=' + r.currency_code + '&from=' + r.from + '&to=' + r.to + '&format=csv').pipe(finalize(() => this.busy.set(false))).subscribe({next: blob => {const url=URL.createObjectURL(blob);const a=document.createElement('a');a.href=url;a.download='finance-' + r.currency_code + '.csv';a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);},error:e=>this.fail(e)});
  }
  fail(e: HttpErrorResponse) { this.error.set(e.error?.errors ? Object.values(e.error.errors).flat().join(' ') : e.error?.message || this.t('Unable to load or save. Check your connection and permissions.', 'تعذر التحميل أو الحفظ. تحقق من الاتصال والصلاحيات.', 'Laden oder Speichern fehlgeschlagen. Verbindung und Berechtigungen prüfen.')); }
}
