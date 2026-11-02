import { ChangeDetectionStrategy, Component, OnInit, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { forkJoin, finalize } from 'rxjs';
import { ApiService } from '../../core/api/api.service';
import { LocaleService } from '../../core/i18n/locale.service';

interface Profile { legal_name:string; display_name:string; email:string; phone:string; address:string; tax_number:string; country_id:number|null; currency_id:number|null; locale:'ar'|'en'|'de'; timezone:string; }
interface Setup { workspace:string; profile:Profile; modules:{code:string;enabled:boolean;allowed?:boolean}[]; can_configure:boolean; checklist:Record<string,boolean>; }
interface Reference { countries:{id:number;iso2:string;name_en:string;name_ar:string}[];currencies:{id:number;code:string}[]; }

@Component({
  selector:'app-onboarding',imports:[FormsModule,RouterLink],changeDetection:ChangeDetectionStrategy.OnPush,
  template:`
    <div class="page-head"><div><p class="eyebrow">MDR · {{ t('Getting started','البداية','Erste Schritte') }}</p><h1>{{ t('Prepare your company','جهّز شركتك للعمل','Ihr Unternehmen einrichten') }}</h1><p>{{ t('Set your company details, then follow the first-sale checklist.','اضبط بيانات الشركة ثم اتبع خطوات أول عملية بيع.','Unternehmensdaten einrichten und den ersten Verkauf vorbereiten.') }}</p></div></div>
    @if(error()){<div class="error" role="alert">{{error()}}</div>}
    @if(saved()){<div class="success" role="status">{{t('Company settings saved.','تم حفظ إعدادات الشركة.','Unternehmenseinstellungen gespeichert.')}}</div>}
    @if(loading()){<p role="status">{{t('Loading…','جار التحميل…','Wird geladen…')}}</p>}
    @if(state();as s){
      <p>{{t('Workspace for sign-in','معرّف مساحة العمل عند الدخول','Kennung bei der Anmeldung')}}: <bdi>{{s.workspace}}</bdi></p>
      <div class="grid">
        <form class="card form-card" (ngSubmit)="save()" #setupForm="ngForm">
          <h2>{{t('Company details','بيانات الشركة','Unternehmensdaten')}}</h2>
          <fieldset [disabled]="busy() || !s.can_configure" class="setup-fields">
            <label>{{t('Legal name','الاسم القانوني','Rechtlicher Name')}}<input name="legal" [(ngModel)]="profile.legal_name" required maxlength="255" /></label>
            <label>{{t('Display name','اسم العرض','Anzeigename')}}<input name="display" [(ngModel)]="profile.display_name" required maxlength="255" /></label>
            <label>{{t('Company email','بريد الشركة','Unternehmens-E-Mail')}}<input type="email" name="email" [(ngModel)]="profile.email" required email maxlength="255" /></label>
            <label>{{t('Phone','الهاتف','Telefon')}}<input name="phone" [(ngModel)]="profile.phone" required maxlength="50" /></label>
            <label>{{t('Address','العنوان','Adresse')}}<input name="address" [(ngModel)]="profile.address" required maxlength="1000" /></label>
            <label>{{t('Tax number, if applicable','الرقم الضريبي إن وجد','Steuernummer, falls vorhanden')}}<input name="tax" [(ngModel)]="profile.tax_number" maxlength="100" /></label>
            <label>{{t('Country','البلد','Land')}}<select name="country" [(ngModel)]="profile.country_id" required><option [ngValue]="null">—</option>@for(c of reference().countries;track c.id){<option [ngValue]="c.id">{{locale.locale()==='ar'?c.name_ar:c.name_en}}</option>}</select></label>
            <label>{{t('Default currency','العملة الافتراضية','Standardwährung')}}<select name="currency" [(ngModel)]="profile.currency_id" required><option [ngValue]="null">—</option>@for(c of reference().currencies;track c.id){<option [ngValue]="c.id">{{c.code}}</option>}</select></label>
            <label>{{t('Company language','لغة الشركة','Unternehmenssprache')}}<select name="locale" [(ngModel)]="profile.locale"><option value="ar">العربية</option><option value="en">English</option><option value="de">Deutsch</option></select></label>
            <label>{{t('Timezone','المنطقة الزمنية','Zeitzone')}}<select name="timezone" [(ngModel)]="profile.timezone">@for(z of zones();track z){<option [value]="z">{{z}}</option>}</select></label>
            <h3>{{t('Activate your workspaces','فعّل أقسام العمل','Arbeitsbereiche aktivieren')}}</h3>
            @for(m of s.modules;track m.code){<label class="check-label"><input type="checkbox" [name]="m.code" [ngModel]="selected[m.code]" (ngModelChange)="selected[m.code]=$event" [disabled]="m.enabled||m.allowed===false" />{{moduleName(m.code)}}</label>}
          </fieldset>
          <p>{{t('Existing documents and balances keep their currency. Previously enabled modules stay enabled.','المستندات والأرصدة الموجودة تحتفظ بعملتها. الوحدات المفعلة سابقًا تبقى مفعلة.','Vorhandene Belege und Salden behalten ihre Währung. Bereits aktivierte Module bleiben aktiv.')}}</p>
          @if(s.can_configure){<button class="primary" [disabled]="busy() || setupForm.invalid">{{t('Save & prepare accounts','حفظ وتجهيز الحسابات','Speichern und Konten vorbereiten')}}</button>}@else{<p>{{t('Ask the company owner to complete these settings.','اطلب من مالك الشركة استكمال الإعدادات.','Bitten Sie den Inhaber, die Einrichtung abzuschließen.')}}</p>}
        </form>
        <section class="card"><h2>{{t('Your first furniture sale','أول عملية بيع مفروشات','Ihr erster Möbelverkauf')}}</h2><p>{{t('Use sample data during the trial. For furniture, use a separate item code for each size, material or color you sell.','استخدم بيانات تجريبية أثناء التجربة. خصص رمز صنف لكل مقاس أو خامة أو لون تبيعه.','Für den Test Beispieldaten verwenden. Jede verkaufte Größe, Ausführung oder Farbe erhält eine eigene Artikelnummer.')}}</p>
          <ol class="setup-checklist">@for(step of steps;track step.key){<li><strong>{{s.checklist[step.key]?'✓':'○'}} {{t(...step.title)}}</strong><p>{{t(...step.description)}}</p><a [routerLink]="step.path">{{t('Open →','فتح ←','Öffnen →')}}</a></li>}</ol>
          <p>{{t('These steps help you get started. Review the trial results before entering real shop data.','هذه الخطوات تساعدك تبدأ. راجع نتائج التجربة قبل إدخال بيانات المحل الفعلية.','Diese Schritte erleichtern den Einstieg. Testergebnisse vor der Eingabe echter Geschäftsdaten prüfen.')}}</p>
        </section>
      </div>
    }
  `,
})
export class OnboardingComponent implements OnInit {
  readonly state=signal<Setup|null>(null);readonly reference=signal<Reference>({countries:[],currencies:[]});readonly loading=signal(true);readonly busy=signal(false);readonly saved=signal(false);readonly error=signal('');
  profile:Profile={legal_name:'',display_name:'',email:'',phone:'',address:'',tax_number:'',country_id:null,currency_id:null,locale:'ar',timezone:'Asia/Damascus'};
  selected:Record<string,boolean>={};
  readonly steps:{key:string;title:[string,string,string];description:[string,string,string];path:string}[]=[
    {key:'company',title:['Company','الشركة','Unternehmen'],description:['Complete contact details and currency.','أكمل بيانات الاتصال والعملة.','Kontaktdaten und Währung ergänzen.'],path:'/setup'},
    {key:'catalog',title:['Furniture & prices','المفروشات والأسعار','Möbel und Preise'],description:['Add a sofa, table or bedroom set as a product.','أضف كنبة أو طاولة أو طقم غرفة كمنتج.','Sofa, Tisch oder Schlafzimmer als Produkt anlegen.'],path:'/catalog'},
    {key:'warehouse',title:['Warehouse & opening stock','المستودع ورصيد البداية','Lager und Anfangsbestand'],description:['Set the stock unit and enter counted opening quantities.','حدد وحدة المخزون وسجّل الكميات الافتتاحية المعدودة.','Lagereinheit und gezählte Anfangsbestände erfassen.'],path:'/inventory'},
    {key:'customer',title:['Customer','العميل','Kunde'],description:['Create a sample customer without real personal data.','أنشئ عميلًا تجريبيًا دون بيانات شخصية حقيقية.','Testkunden ohne echte persönliche Daten anlegen.'],path:'/crm/customers'},
    {key:'sale',title:['Quotation → invoice → payment','عرض سعر ← فاتورة ← تحصيل','Angebot → Rechnung → Zahlung'],description:['Review a quote, issue an invoice and record a deposit or full payment.','راجع عرض سعر، أصدر فاتورة وسجّل عربونًا أو تحصيلًا كاملًا.','Angebot prüfen, Rechnung ausstellen und Anzahlung oder Vollzahlung erfassen.'],path:'/sales'},
  ];
  constructor(private api:ApiService,public locale:LocaleService){}
  t(en:string,ar:string,de:string){return this.locale.t(en,ar,de);}
  moduleName(code:string){const labels:Record<string,[string,string,string]>={crm:['Customers','العملاء','Kunden'],sales:['Sales','المبيعات','Vertrieb'],inventory:['Inventory & purchasing','المخزون والمشتريات','Lager und Einkauf'],finance:['Finance','المالية','Finanzen']};return this.t(...labels[code]);}
  zones(){return [...new Set(['Asia/Damascus','Europe/Berlin','UTC',this.profile.timezone])];}
  ngOnInit(){forkJoin({setup:this.api.get<{data:Setup}>('/onboarding'),reference:this.api.get<{data:Reference}>('/reference-data')}).pipe(finalize(()=>this.loading.set(false))).subscribe({next:r=>{this.reference.set(r.reference.data);this.apply(r.setup.data);},error:e=>this.fail(e)});}
  apply(s:Setup){this.state.set(s);this.profile={...s.profile};this.selected=Object.fromEntries(s.modules.map(m=>[m.code,m.enabled]));}
  save(){if(this.busy())return;this.busy.set(true);this.saved.set(false);this.error.set('');const payload={...this.profile,modules:Object.keys(this.selected).filter(k=>this.selected[k])};this.api.put<{data:Setup}>('/onboarding',payload).pipe(finalize(()=>this.busy.set(false))).subscribe({next:r=>{this.apply(r.data);this.locale.set(this.profile.locale);this.saved.set(true);},error:e=>this.fail(e)});}
  fail(e:{error?:{errors?:Record<string,string[]>;message?:string}}){this.error.set(e.error?.errors?Object.values(e.error.errors).flat().join(' '):e.error?.message||this.t('Unable to save. Check your connection and permissions.','تعذر الحفظ. تحقق من الاتصال والصلاحيات.','Speichern fehlgeschlagen. Verbindung und Berechtigungen prüfen.'));}
}
