import { TranslatePipe } from '../../core/i18n/translate.pipe';
import {
  ChangeDetectionStrategy,
  Component,
  OnInit,
  signal,
} from '@angular/core';
import {
  FormControl,
  FormGroup,
  ReactiveFormsModule,
  Validators,
} from '@angular/forms';
import { HttpErrorResponse } from '@angular/common/http';
import { ApiService } from '../../core/api/api.service';
interface Lead {
  id: string;
  name: string;
  company_name?: string;
  email?: string;
  phone?: string;
  stage: string;
  source?: string;
  estimated_value?: string;
  currency_code?: string;
}
@Component({
  selector: 'app-crm-leads',
  imports: [TranslatePipe,ReactiveFormsModule],
  template: ` <div class="page-head">
      <div>
        <h1>{{ "CRM · Leads" | translate }}</h1>
        <p>{{ "Track prospects and convert qualified leads into customers." | translate }}</p>
      </div>
    </div>
    @if (success()) {
      <div class="success">{{ success() }}</div>
    }
    @if (error()) {
      <div class="error">{{ error() }}</div>
    }
    <div class="grid crm-grid">
      <form class="card form-card" [formGroup]="form" (ngSubmit)="create()">
        <h3>{{ editingId ? ('Edit lead' | translate) : ('Create lead' | translate) }}</h3>
        <label
          >{{ "Name" | translate }}<input formControlName="name" />
          @if (form.controls.name.touched && form.controls.name.invalid) {
            <small class="field-error">{{ "Name is required." | translate }}</small>
          }</label
        ><label>{{ "Company" | translate }}<input formControlName="company_name" /></label
        ><label>{{ "Email" | translate }}<input type="email" formControlName="email" /></label
        ><label>{{ "Phone" | translate }}<input formControlName="phone" /></label
        ><label
          >{{ "Stage" | translate }}<select formControlName="stage">
            <option value="new">{{ "New" | translate }}</option>
            <option value="contacted">{{ "Contacted" | translate }}</option>
            <option value="qualified">{{ "Qualified" | translate }}</option>
            <option value="proposal">{{ "Proposal" | translate }}</option>
            <option value="won">{{ "Won" | translate }}</option>
            <option value="lost">{{ "Lost" | translate }}</option>
          </select></label
        ><label>{{ "Source" | translate }}<input formControlName="source" /></label
        ><label
          >{{ "Estimated value" | translate }}<input
            type="number"
            min="0"
            formControlName="estimated_value" /></label
        ><label
          >{{ "Currency" | translate }}<input
            maxlength="3"
            formControlName="currency_code"
            placeholder="EUR" /></label
        ><button class="primary" [disabled]="submitting()">
          {{
            submitting()
              ? ('Saving...' | translate)
              : editingId
                ? ('Save changes' | translate)
                : ('Create lead' | translate)
          }}
        </button>
        @if (editingId) {
          <button type="button" (click)="reset()">{{ "Cancel edit" | translate }}</button>
        }
      </form>
      <div class="card table-card">
        <div class="sales-filters">
          <input [formControl]="search" placeholder="Search leads" /><select
            [formControl]="stageFilter"
          >
            <option value="">{{ "All stages" | translate }}</option>
            @for (stage of stages; track stage) {
              <option [value]="stage">{{ stage }}</option>
            }</select
          ><button (click)="load()">{{ "Search" | translate }}</button>
        </div>
        <table>
          <thead>
            <tr>
              <th>{{ "Name" | translate }}</th>
              <th>{{ "Company" | translate }}</th>
              <th>{{ "Stage" | translate }}</th>
              <th>{{ "Value" | translate }}</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            @for (lead of leads(); track lead.id) {
              <tr>
                <td>{{ lead.name }}</td>
                <td>{{ lead.company_name || '-' }}</td>
                <td>
                  <span class="badge">{{ lead.stage }}</span>
                </td>
                <td>
                  {{ lead.estimated_value || '-' }}
                  {{ lead.currency_code || '' }}
                </td>
                <td>
                  <button (click)="edit(lead)" [disabled]="submitting()">
                    {{ "Edit" | translate }}</button>
                  @if (lead.stage !== 'won' && lead.stage !== 'lost') {
                    <button (click)="convert(lead)">{{ "Convert" | translate }}</button>
                  }
                </td>
              </tr>
            } @empty {
              <tr>
                <td colspan="5">{{ "No leads yet." | translate }}</td>
              </tr>
            }
          </tbody>
        </table>
        <div class="pagination">
          <button (click)="load(page() - 1)" [disabled]="page() <= 1">
            {{ "Previous" | translate }}</button
          ><span>{{ page() }} / {{ lastPage() }}</span
          ><button (click)="load(page() + 1)" [disabled]="page() >= lastPage()">
            {{ "Next" | translate }}</button>
        </div>
      </div>
    </div>`,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class LeadsComponent implements OnInit {
  editingId: string | null = null;
  readonly page = signal(1);
  readonly lastPage = signal(1);
  readonly search = new FormControl('', { nonNullable: true });
  readonly stageFilter = new FormControl('', { nonNullable: true });
  readonly stages = [
    'new',
    'contacted',
    'qualified',
    'proposal',
    'won',
    'lost',
  ];
  readonly leads = signal<Lead[]>([]);
  readonly error = signal('');
  readonly success = signal('');
  readonly submitting = signal(false);
  readonly form = new FormGroup({
    name: new FormControl('', {
      nonNullable: true,
      validators: [Validators.required],
    }),
    company_name: new FormControl('', { nonNullable: true }),
    email: new FormControl('', {
      nonNullable: true,
      validators: [Validators.email],
    }),
    phone: new FormControl('', { nonNullable: true }),
    stage: new FormControl('new', { nonNullable: true }),
    source: new FormControl('', { nonNullable: true }),
    estimated_value: new FormControl<number | null>(null),
    currency_code: new FormControl('', { nonNullable: true }),
  });
  constructor(private api: ApiService) {}
  ngOnInit() {
    this.load();
  }
  load(page = 1) {
    this.api
      .get<{ data: Lead[]; meta: { current_page: number; last_page: number } }>(
        '/crm/leads?' +
          new URLSearchParams({
            page: String(page),
            search: this.search.value,
            stage: this.stageFilter.value,
          }),
      )
      .subscribe({
        next: (r) => {
          this.leads.set(r.data);
          this.page.set(r.meta.current_page);
          this.lastPage.set(r.meta.last_page);
        },
        error: (e) => this.error.set(this.msg(e)),
      });
  }
  create() {
    this.error.set('');
    this.success.set('');
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      this.error.set('Please correct the highlighted fields.');
      return;
    }
    this.submitting.set(true);
    const raw = this.form.getRawValue();
    const payload = {
      ...raw,
      company_name: raw.company_name || null,
      email: raw.email || null,
      phone: raw.phone || null,
      source: raw.source || null,
      currency_code: raw.currency_code ? raw.currency_code.toUpperCase() : null,
    };
    const request = this.editingId
      ? this.api.put('/crm/leads/' + this.editingId, payload)
      : this.api.post('/crm/leads', payload);
    request.subscribe({
      next: () => {
        this.success.set('Lead saved successfully.');
        this.editingId = null;
        this.form.reset({
          name: '',
          company_name: '',
          email: '',
          phone: '',
          stage: 'new',
          source: '',
          estimated_value: null,
          currency_code: '',
        });
        this.submitting.set(false);
        this.load();
      },
      error: (e) => {
        this.error.set(this.msg(e));
        this.submitting.set(false);
      },
    });
  }
  edit(lead: Lead) {
    this.editingId = lead.id;
    this.form.setValue({
      name: lead.name,
      company_name: lead.company_name || '',
      email: lead.email || '',
      phone: lead.phone || '',
      stage: lead.stage,
      source: lead.source || '',
      estimated_value: lead.estimated_value
        ? Number(lead.estimated_value)
        : null,
      currency_code: lead.currency_code || '',
    });
  }
  reset() {
    this.editingId = null;
    this.form.reset({ stage: 'new' });
  }
  convert(lead: Lead) {
    this.error.set('');
    this.api.post(`/crm/leads/${lead.id}/convert`, {}).subscribe({
      next: () => {
        this.success.set('Lead converted to customer.');
        this.load();
      },
      error: (e) => this.error.set(this.msg(e)),
    });
  }
  private msg(e: HttpErrorResponse) {
    const validation = e.error?.errors
      ? Object.values(e.error.errors).flat().join(' ')
      : '';
    return validation || e.error?.message || 'Request failed.';
  }
}
