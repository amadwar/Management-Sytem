import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import {
  HttpTestingController,
  provideHttpClientTesting,
} from '@angular/common/http/testing';
import { beforeEach, afterEach, describe, it, expect } from 'vitest';
import { SalesComponent } from './sales.component';

describe('Sales workflow', () => {
  let component: SalesComponent;
  let http: HttpTestingController;
  const invoice = {
    id: 'invoice-1',
    number: 'INV-2026-000001',
    kind: 'invoice',
    status: 'issued',
    version: 2,
    customer_id: 'customer-1',
    customer: { name: 'Customer' },
    currency_code: 'EUR',
    issue_date: '2026-09-10',
    due_date: null,
    notes: '',
    lines: [
      {
        description: 'Consulting',
        quantity: 2,
        unit: 'hour',
        unit_price: 100,
        discount_percent: 10,
        tax_percent: 19,
        total: '214.20',
      },
    ],
    subtotal: '200',
    discount_total: '20',
    tax_total: '34.2',
    total: '214.2',
    paid_total: '0',
    balance: '214.2',
    transitions: ['cancelled'],
    payments: [],
    events: [],
  };
  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [SalesComponent],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    component = TestBed.createComponent(SalesComponent).componentInstance;
    http = TestBed.inject(HttpTestingController);
  });
  afterEach(() => http.verify());
  it('reuses a payment key after a network failure and rotates it only after success', () => {
    component.payment.amount = 100;
    component.pay(invoice);
    const first = http.expectOne((r) => r.url.endsWith('/invoice-1/payments'));
    const key = first.request.body.idempotency_key;
    first.error(new ProgressEvent('network error'));
    expect(component.busy()).toBe(false);
    component.pay(invoice);
    const retry = http.expectOne((r) => r.url.endsWith('/invoice-1/payments'));
    expect(retry.request.body.idempotency_key).toBe(key);
    retry.flush({
      data: { ...invoice, status: 'partially_paid', balance: '114.2' },
    });
    http
      .expectOne((r) => r.url.includes('/sales/documents?'))
      .flush({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } });
    component.pay(invoice);
    const next = http.expectOne((r) => r.url.endsWith('/invoice-1/payments'));
    expect(next.request.body.idempotency_key).not.toBe(key);
    next.error(new ProgressEvent('network error'));
  });
  it('submits draft edits with the server version and without serialized computed totals', () => {
    component.edit({ ...invoice, status: 'draft' });
    http
      .expectOne((r) => r.url.includes('/catalog-items?'))
      .flush({ data: [] });
    component.save(true);
    const request = http.expectOne((r) =>
      r.url.endsWith('/sales/documents/invoice-1'),
    );
    expect(request.request.method).toBe('PUT');
    expect(request.request.body.version).toBe(2);
    expect(request.request.body.lines[0].total).toBeUndefined();
    expect(request.request.body.total).toBeUndefined();
    request.flush({ data: { ...invoice, version: 3, status: 'draft' } });
    http
      .expectOne((r) => r.url.includes('/sales/documents?'))
      .flush({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } });
    expect(component.editor()).toBe(false);
  });
  it('prevents a second payment request while the first is in flight', () => {
    component.payment.amount = 100;
    component.pay(invoice);
    component.pay(invoice);
    const requests = http.match((r) => r.url.endsWith('/payments'));
    expect(requests.length).toBe(1);
    requests[0].error(new ProgressEvent('network error'));
  });
  it('submits a reasoned correction once and replaces the displayed invoice balance',()=>{
    component.voidPaymentId='payment-1';component.voidReason='Duplicate entry';component.voidPayment(invoice);component.voidPayment(invoice);
    const req=http.expectOne(r=>r.url.endsWith('/invoice-1/payments/payment-1/void'));expect(req.request.body.reason).toBe('Duplicate entry');req.flush({data:{...invoice,balance:'214.2'}});
    http.expectOne(r=>r.url.includes('/sales/documents?')).flush({data:[],meta:{current_page:1,last_page:1,total:0}});expect(component.voidPaymentId).toBe('');expect(component.selected()?.balance).toBe('214.2');
  });
});
