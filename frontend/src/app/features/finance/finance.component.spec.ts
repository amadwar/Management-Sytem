import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { FinanceComponent } from './finance.component';
import { LocaleService } from '../../core/i18n/locale.service';

describe('Finance workspace', () => {
  let component: FinanceComponent;
  let http: HttpTestingController;
  const empty = {data:[],meta:{current_page:1,last_page:1,total:0}};
  beforeEach(() => {
    TestBed.configureTestingModule({imports:[FinanceComponent],providers:[provideHttpClient(),provideHttpClientTesting()]});
    component=TestBed.createComponent(FinanceComponent).componentInstance;
    http=TestBed.inject(HttpTestingController);
    component.mode='entries';
  });
  afterEach(() => http.verify());

  it('retains the request key after a lost response and prevents duplicate submissions', () => {
    component.newDraft();
    const key=component.draft.idempotency_key;
    component.saveDraft();component.saveDraft();
    const first=http.expectOne(r=>r.url.endsWith('/finance/entries'));
    first.error(new ProgressEvent('offline'));
    expect(component.creating()).toBe(true);
    component.saveDraft();
    const retry=http.expectOne(r=>r.url.endsWith('/finance/entries'));
    expect(retry.request.body.idempotency_key).toBe(key);
    retry.flush({data:{id:'saved'}});
    http.expectOne(r=>r.url.includes('/finance/entries?')).flush(empty);
    expect(component.creating()).toBe(false);
    expect(component.draft.idempotency_key).not.toBe(key);
    TestBed.inject(LocaleService).set('ar');
    expect(component.message()).toBe('تم الحفظ بنجاح.');
  });

  it('ignores late responses from another currency or section', () => {
    component.load();
    const old=http.expectOne(r=>r.url.includes('/finance/entries?'));
    component.currency='SYP';component.switchTab('sources');
    http.expectOne(r=>r.url.includes('/finance/sources?')&&r.url.includes('currency_code=SYP')).flush({...empty,data:[{id:'syp'}]});
    old.flush({...empty,data:[{id:'eur'}],meta:{current_page:1,last_page:8,total:150}});
    expect(component.sources()[0].id).toBe('syp');
    expect(component.entries()).toHaveLength(0);
    expect(component.lastPage()).toBe(1);
  });

  it('does not post period closure without explicit confirmation', () => {
    component.closeDate=component.today;
    component.closePeriod();
    http.expectNone(r=>r.url.endsWith('/period/close'));
    component.mode='period';component.closeConfirmed=true;component.closePeriod();
    http.expectOne(r=>r.url.endsWith('/period/close')).flush({data:{closed_through:component.today}});
    expect(component.closedThrough()).toBe(component.today);
    expect(component.closeConfirmed).toBe(false);
  });

  it('changes labels and account names in all three languages without rounding money through floats', () => {
    const locale=TestBed.inject(LocaleService);
    locale.set('de');expect(component.label('collection')).toBe('Zahlungseingang');
    expect(component.accountName('Cash / الصندوق / Kasse')).toBe('Kasse');
    expect(component.money('9999999999999.1000')).toBe('9.999.999.999.999,10');
    locale.set('ar');expect(component.label('collection')).toBe('تحصيل');expect(document.documentElement.dir).toBe('rtl');
    locale.set('en');expect(component.label('collection')).toBe('Collection');expect(document.documentElement.dir).toBe('ltr');
  });

  it('does not send financial writes again after a permission failure', () => {
    component.book('payment','payment-id');
    const request=http.expectOne(r=>r.url.endsWith('/sources/payment/payment-id'));
    request.flush({message:'Forbidden'},{status:403,statusText:'Forbidden'});
    expect(component.busy()).toBe(false);
    expect(component.error()).toBe('Forbidden');
    http.expectNone(r=>r.method==='POST');
  });

  it('turns a simple expense into exact balanced lines using the selected currency accounts', () => {
    const base={name:'Account',currency_code:'EUR',currency_precision:2,is_active:true};
    component.accounts.set([{...base,id:'expense',code:'5000',type:'expense',is_cash:false},{...base,id:'bank',code:'1010',type:'asset',is_cash:true}]);
    component.newDraft('expense');component.quickSettlement='bank';component.quickAmount='1234567890.12';
    component.saveDraft();
    const req=http.expectOne(r=>r.url.endsWith('/finance/entries'));
    expect(req.request.body.lines).toEqual([{account_id:'expense',debit:'1234567890.12',credit:'0'},{account_id:'bank',debit:'0',credit:'1234567890.12'}]);
    req.error(new ProgressEvent('offline'));
    component.quickCategory='bank';component.saveDraft();http.expectNone(r=>r.method==='POST');
  });
});
