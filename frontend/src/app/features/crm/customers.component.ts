import { TranslatePipe } from '../../core/i18n/translate.pipe';
import {
  ChangeDetectionStrategy,
  Component,
  OnInit,
  signal,
} from '@angular/core';
import {
  ReactiveFormsModule,
  FormControl,
  FormGroup,
  Validators,
} from '@angular/forms';
import { HttpErrorResponse } from '@angular/common/http';
import { RouterLink } from '@angular/router';
import { ApiService } from '../../core/api/api.service';

interface Customer {
  id: string;
  type: 'person' | 'company';
  status: 'active' | 'inactive' | 'prospect' | 'blocked';
  name: string;
  company_name?: string | null;
  email?: string | null;
  phone?: string | null;
  source?: string | null;
}

@Component({
  selector: 'app-crm-customers',
  imports: [TranslatePipe,ReactiveFormsModule, RouterLink],
  template: `
    <div class="page-head">
      <div>
        <h1>{{ "CRM · Customers" | translate }}</h1>
        <p>{{ "Manage people and company accounts inside this workspace." | translate }}</p>
      </div>
    </div>

    @if (successMessage()) {
      <div class="success">{{ successMessage() }}</div>
    }
    @if (errorMessage()) {
      <div class="error">{{ errorMessage() }}</div>
    }

    <div class="grid crm-grid">
      <form class="card form-card" [formGroup]="form" (ngSubmit)="create()">
        <h3>{{ "Create customer" | translate }}</h3>

        <label
          >{{ "Type" | translate }}<select formControlName="type">
            <option value="company">{{ "Company" | translate }}</option>
            <option value="person">{{ "Person" | translate }}</option>
          </select>
        </label>

        <label
          >{{ "Name" | translate }}<input
            formControlName="name"
            (blur)="form.controls.name.markAsTouched()"
          />
          @if (
            form.controls.name.touched &&
            form.controls.name.hasError('required')
          ) {
            <small class="field-error">{{ "Name is required." | translate }}</small>
          }
        </label>

        <label
          >{{ "Company name" | translate }}<input formControlName="company_name" />
        </label>

        <label
          >{{ "Email" | translate }}<input
            formControlName="email"
            type="email"
            (blur)="form.controls.email.markAsTouched()"
          />
          @if (
            form.controls.email.touched && form.controls.email.hasError('email')
          ) {
            <small class="field-error">{{ "Enter a valid email address." | translate }}</small>
          }
        </label>

        <label
          >{{ "Phone" | translate }}<input formControlName="phone" />
        </label>

        <label
          >{{ "Status" | translate }}<select formControlName="status">
            <option value="active">{{ "Active" | translate }}</option>
            <option value="prospect">{{ "Prospect" | translate }}</option>
            <option value="inactive">{{ "Inactive" | translate }}</option>
            <option value="blocked">{{ "Blocked" | translate }}</option>
          </select>
        </label>

        <label
          >{{ "Source" | translate }}<input
            formControlName="source"
            placeholder="Referral, website, campaign..."
          />
        </label>

        <label
          >{{ "Description" | translate }}<textarea formControlName="description" rows="4"></textarea>
        </label>

        <button class="primary" type="submit" [disabled]="submitting()">
          {{ submitting() ? ('Creating...' | translate) : ('Create customer' | translate) }}
        </button>
      </form>

      <div>
        <div class="card crm-toolbar">
          <input
            [formControl]="search"
            placeholder="Search name, email or phone"
          />
          <select [formControl]="statusFilter">
            <option value="">{{ "All statuses" | translate }}</option>
            <option value="active">{{ "Active" | translate }}</option>
            <option value="prospect">{{ "Prospect" | translate }}</option>
            <option value="inactive">{{ "Inactive" | translate }}</option>
            <option value="blocked">{{ "Blocked" | translate }}</option>
          </select>
          <button (click)="load()">{{ "Search" | translate }}</button>
        </div>

        <div class="card table-card">
          @if (loading()) {
            <p>{{ "Loading customers..." | translate }}</p>
          } @else {
            <table>
              <thead>
                <tr>
                  <th>{{ "Name" | translate }}</th>
                  <th>{{ "Type" | translate }}</th>
                  <th>{{ "Email" | translate }}</th>
                  <th>{{ "Phone" | translate }}</th>
                  <th>{{ "Status" | translate }}</th>
                </tr>
              </thead>
              <tbody>
                @for (customer of customers(); track customer.id) {
                  <tr>
                    <td>
                      <a [routerLink]="['/crm/customers', customer.id]">{{
                        customer.name
                      }}</a>
                    </td>
                    <td>{{ customer.type  | translate }}</td>
                    <td>{{ customer.email || '-' }}</td>
                    <td>{{ customer.phone || '-' }}</td>
                    <td>
                      <span class="badge">{{ customer.status  | translate }}</span>
                    </td>
                  </tr>
                } @empty {
                  <tr>
                    <td colspan="5">{{ "No customers found." | translate }}</td>
                  </tr>
                }
              </tbody>
            </table>
            <div class="pagination">
              <button
                (click)="load(page() - 1)"
                [disabled]="page() <= 1 || loading()"
              >
                {{ "Previous" | translate }}</button
              ><span>{{ page() }} / {{ lastPage() }}</span
              ><button
                (click)="load(page() + 1)"
                [disabled]="page() >= lastPage() || loading()"
              >
                {{ "Next" | translate }}</button>
            </div>
          }
        </div>
      </div>
    </div>
  `,
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class CustomersComponent implements OnInit {
  readonly page = signal(1);
  readonly lastPage = signal(1);
  readonly customers = signal<Customer[]>([]);
  readonly loading = signal(false);
  readonly submitting = signal(false);
  readonly errorMessage = signal('');
  readonly successMessage = signal('');
  readonly search = new FormControl('', { nonNullable: true });
  readonly statusFilter = new FormControl('', { nonNullable: true });

  readonly form = new FormGroup({
    type: new FormControl<'person' | 'company'>('company', {
      nonNullable: true,
      validators: [Validators.required],
    }),
    status: new FormControl<'active' | 'inactive' | 'prospect' | 'blocked'>(
      'active',
      { nonNullable: true, validators: [Validators.required] },
    ),
    name: new FormControl('', {
      nonNullable: true,
      validators: [Validators.required, Validators.maxLength(255)],
    }),
    company_name: new FormControl('', { nonNullable: true }),
    email: new FormControl('', {
      nonNullable: true,
      validators: [Validators.email],
    }),
    phone: new FormControl('', { nonNullable: true }),
    source: new FormControl('', { nonNullable: true }),
    description: new FormControl('', { nonNullable: true }),
  });

  constructor(private api: ApiService) {}

  ngOnInit(): void {
    this.load();
  }

  load(page = 1): void {
    this.loading.set(true);
    this.errorMessage.set('');
    const params = new URLSearchParams();
    params.set('page', String(page));
    if (this.search.value.trim())
      params.set('search', this.search.value.trim());
    if (this.statusFilter.value) params.set('status', this.statusFilter.value);
    const query = params.toString() ? `?${params}` : '';
    this.api
      .get<{
        data: Customer[];
        meta: { current_page: number; last_page: number };
      }>(`/crm/customers${query}`)
      .subscribe({
        next: (response) => {
          this.customers.set(response.data);
          this.page.set(response.meta.current_page);
          this.lastPage.set(response.meta.last_page);
          this.loading.set(false);
        },
        error: (error: HttpErrorResponse) => {
          this.errorMessage.set(this.message(error));
          this.loading.set(false);
        },
      });
  }

  create(): void {
    this.errorMessage.set('');
    this.successMessage.set('');
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      this.errorMessage.set('Please correct the highlighted fields.');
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
      description: raw.description || null,
    };

    this.api.post('/crm/customers', payload).subscribe({
      next: () => {
        this.successMessage.set('Customer created successfully.');
        this.form.reset({
          type: 'company',
          status: 'active',
          name: '',
          company_name: '',
          email: '',
          phone: '',
          source: '',
          description: '',
        });
        this.submitting.set(false);
        this.load();
      },
      error: (error: HttpErrorResponse) => {
        this.errorMessage.set(this.message(error));
        this.submitting.set(false);
      },
    });
  }

  private message(error: HttpErrorResponse): string {
    if (error.status === 403 && error.error?.message?.includes('module'))
      return 'CRM is not enabled for this company. Enable it under Modules first.';
    const validation = error.error?.errors
      ? Object.values(error.error.errors).flat().join(' ')
      : '';
    return (
      validation || error.error?.message || 'An unexpected error occurred.'
    );
  }
}
