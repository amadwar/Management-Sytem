import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { OnboardingComponent } from './onboarding.component';

describe('Company preparation',()=>{
  let component:OnboardingComponent;let http:HttpTestingController;
  const profile={legal_name:'Test',display_name:'Furniture',email:'pilot@example.test',phone:'000',address:'Test address',tax_number:'',country_id:1,currency_id:1,locale:'ar' as const,timezone:'Asia/Damascus'};
  const setup={workspace:'pilot',profile,modules:[{code:'crm',enabled:true},{code:'finance',enabled:false}],can_configure:true,checklist:{company:true}};
  beforeEach(()=>{TestBed.configureTestingModule({imports:[OnboardingComponent],providers:[provideHttpClient(),provideHttpClientTesting(),provideRouter([])]});component=TestBed.createComponent(OnboardingComponent).componentInstance;http=TestBed.inject(HttpTestingController);});
  afterEach(()=>http.verify());
  it('saves selected modules once and switches to the saved company language',()=>{
    component.apply(setup);component.selected['finance']=true;component.save();component.save();
    const req=http.expectOne(r=>r.url.endsWith('/onboarding'));expect(req.request.body.modules).toEqual(['crm','finance']);expect(req.request.body.tenant_id).toBeUndefined();
    req.flush({data:setup});expect(component.locale.locale()).toBe('ar');expect(component.saved()).toBe(true);expect(component.busy()).toBe(false);
  });
  it('retains entered company details after a network failure',()=>{
    component.apply(setup);component.profile.phone='123';component.save();http.expectOne(r=>r.url.endsWith('/onboarding')).error(new ProgressEvent('offline'));expect(component.profile.phone).toBe('123');expect(component.busy()).toBe(false);expect(component.saved()).toBe(false);
  });
});
