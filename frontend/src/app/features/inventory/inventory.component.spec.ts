import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { beforeEach, afterEach, describe, it, expect } from 'vitest';
import { InventoryComponent } from './inventory.component';

describe('Inventory workflow', () => {
  let component: InventoryComponent;
  let http: HttpTestingController;
  beforeEach(() => {
    TestBed.configureTestingModule({ imports: [InventoryComponent], providers: [provideHttpClient(), provideHttpClientTesting()] });
    component = TestBed.createComponent(InventoryComponent).componentInstance;
    http = TestBed.inject(HttpTestingController);
    component.mode = 'documents';
  });
  afterEach(() => http.verify());
  const emptyPage = {data:[],meta:{current_page:1,last_page:1,total:0}};
  it('prevents duplicate creation and retains the same key after a network failure', () => {
    component.newDocument();
    component.draft!.warehouse_id='warehouse';
    component.draft!.lines[0].catalog_item_id='product';
    component.saveDocument();
    component.saveDocument();
    const first=http.expectOne(r=>r.url.endsWith('/inventory/documents'));
    const key=first.request.body.idempotency_key;
    expect(component.busy()).toBe(true);
    first.error(new ProgressEvent('offline'));
    expect(component.busy()).toBe(false);
    component.saveDocument();
    const retry=http.expectOne(r=>r.url.endsWith('/inventory/documents'));
    expect(retry.request.body.idempotency_key).toBe(key);
    retry.flush({data:{id:'doc',number:'ADJ-1',status:'draft'}});
    http.expectOne(r=>r.url.includes('/inventory/documents?')).flush(emptyPage);
    expect(component.draft).toBeNull();
  });
  it('sends only editable fields and excludes totals and received quantities', () => {
    component.newDocument();
    component.draft!.lines[0]={...component.emptyLine(),catalog_item_id:'p',total:'999',received_quantity:'999'};
    component.saveDocument();
    const req=http.expectOne(r=>r.url.endsWith('/inventory/documents'));
    expect(req.request.body.lines[0].total).toBeUndefined();
    expect(req.request.body.lines[0].received_quantity).toBeUndefined();
    req.flush({message:'Validation error'}, {status:422,statusText:'Unprocessable'});
  });
  it('refreshes a stale document without silently repeating a stock posting', () => {
    const doc={id:'doc',version:1} as Parameters<InventoryComponent['transition']>[0];
    component.transition(doc,'posted');
    component.transition(doc,'posted');
    const req=http.expectOne(r=>r.url.endsWith('/doc/status'));
    expect(req.request.body).toEqual({status:'posted',version:1});
    req.flush({message:'Stock changed'}, {status:409,statusText:'Conflict'});
    http.expectOne(r=>r.url.endsWith('/documents/doc')).flush({data:{...doc,version:2}});
    expect(component.error()).toBe('Stock changed');
    expect(component.selected()?.version).toBe(2);
  });
  it('prepares only unreceived order lines for a partial goods receipt', () => {
    const order={id:'po',lines:[{catalog_item_id:'a',quantity:'5.2500',received_quantity:'2.1250'},{catalog_item_id:'b',quantity:'1.0000',received_quantity:'1.0000'}]} as Parameters<InventoryComponent['receive']>[0];
    component.receive(order);
    expect(component.draft?.kind).toBe('receipt');
    expect(component.draft?.source_id).toBe('po');
    expect(component.draft?.lines).toHaveLength(1);
    expect(component.draft?.lines[0].quantity).toBe('3.1250');
  });
  it('ignores a late response from the previous section', () => {
    component.load(1);
    const documents=http.expectOne(r=>r.url.includes('/documents?'));
    component.switchTab('products');
    http.expectOne(r=>r.url.includes('/products?')).flush({...emptyPage,data:[{id:'product',name:'Item'}],meta:{current_page:1,last_page:1,total:1}});
    documents.flush({...emptyPage,meta:{current_page:1,last_page:1,total:99}});
    expect(component.total()).toBe(1);
    expect(component.products()[0].id).toBe('product');
  });
});
