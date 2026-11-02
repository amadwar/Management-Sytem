import { Component, inject, signal } from "@angular/core";
import { FormsModule } from "@angular/forms";
import { Router, RouterLink } from "@angular/router";
import { ApiService } from "../../core/api/api.service";
import { PlatformUi, Company, Page } from "./platform-ui.service";

@Component({
  selector: "app-platform-companies",
  imports: [FormsModule, RouterLink],
  template: ` <div class="pa-heading">
      <div>
        <span class="pa-eyebrow">{{
          ui.t("UNTERNEHMEN", "COMPANIES", "الشركات")
        }}</span>
        <h1>
          {{ ui.t("Für jeden Kunden.", "For every customer.", "لكل عميل.") }}
        </h1>
        <p>
          {{
            ui.t(
              "Zugänge, Funktionen und Abonnements zentral verwalten.",
              "Manage access, features and subscriptions in one place.",
              "إدارة الوصول والوظائف والاشتراكات من مكان واحد."
            )
          }}
        </p>
      </div>
      <button class="pa-primary" (click)="creating.set(!creating())">
        {{
          creating()
            ? ui.t("Schließen", "Close", "إغلاق")
            : ui.t("+ Unternehmen anlegen", "+ New company", "+ شركة جديدة")
        }}
      </button>
    </div>
    @if (error()) {
      <div class="pa-alert" role="alert">{{ error() }}</div>
    }
    @if (creating()) {
      <section class="pa-panel">
        <div class="pa-panel-head">
          <div>
            <h2>
              {{ ui.t("Neues Unternehmen", "New company", "شركة جديدة") }}
            </h2>
            <p>
              {{
                ui.t(
                  "Zuerst anlegen, anschließend Tarif oder Testphase freischalten.",
                  "Create the company, then enable a plan or free trial.",
                  "أنشئ الشركة ثم فعّل خطة أو تجربة مجانية."
                )
              }}
            </p>
          </div>
        </div>
        <form #f="ngForm" class="pa-form" (ngSubmit)="create(f.valid === true)">
          <label
            >{{ ui.t("Anzeigename", "Display name", "الاسم المعروض")
            }}<input
              name="display_name"
              [(ngModel)]="draft.display_name"
              required
              maxlength="255" /></label
          ><label
            >{{
              ui.t(
                "Offizieller Firmenname",
                "Legal company name",
                "الاسم القانوني"
              )
            }}<input
              name="legal_name"
              [(ngModel)]="draft.legal_name"
              required
              maxlength="255"
          /></label>
          <label
            >{{
              ui.t(
                "Arbeitsbereich / Kennung",
                "Workspace / identifier",
                "معرّف مساحة العمل"
              )
            }}<input
              name="slug"
              [(ngModel)]="draft.slug"
              required
              pattern="[a-zA-Z0-9_-]+"
              maxlength="100"
              dir="ltr"
            /><small>{{
              ui.t(
                "Buchstaben, Zahlen, Bindestrich oder Unterstrich.",
                "Letters, digits, hyphens or underscores.",
                "حروف وأرقام وشرطة أو شرطة سفلية."
              )
            }}</small></label
          ><label
            >{{ ui.t("Firmen-E-Mail", "Company email", "بريد الشركة")
            }}<input
              name="organization_email"
              type="email"
              email
              [(ngModel)]="draft.organization_email"
              required
          /></label>
          <label
            >{{ ui.t("Name des Inhabers", "Owner name", "اسم المالك")
            }}<input
              name="owner_name"
              [(ngModel)]="draft.owner_name"
              required /></label
          ><label
            >{{ ui.t("E-Mail des Inhabers", "Owner email", "بريد المالك")
            }}<input
              name="owner_email"
              type="email"
              email
              [(ngModel)]="draft.owner_email"
              required
          /></label>
          <label
            >{{
              ui.t("Startpasswort", "Initial password", "كلمة المرور الأولية")
            }}<input
              name="owner_password"
              type="password"
              autocomplete="new-password"
              [(ngModel)]="draft.owner_password"
              required
              minlength="12"
            /><small>{{
              ui.t(
                "Mindestens 12 Zeichen. Separat an den Inhaber weitergeben.",
                "At least 12 characters. Share separately with the owner.",
                "12 محرفاً على الأقل. أرسلها للمالك بشكل منفصل."
              )
            }}</small></label
          ><label
            >{{ ui.t("Sprache", "Language", "اللغة")
            }}<select name="locale" [(ngModel)]="draft.locale">
              <option value="de">Deutsch</option>
              <option value="en">English</option>
              <option value="ar">العربية</option>
            </select></label
          >
          <label
            >{{ ui.t("Zeitzone", "Time zone", "المنطقة الزمنية")
            }}<select name="timezone" [(ngModel)]="draft.timezone">
              <option>Europe/Berlin</option>
              <option>Asia/Damascus</option>
              <option>UTC</option>
            </select></label
          >
          <div class="pa-actions">
            <button class="pa-primary" [disabled]="busy() || !f.valid">
              {{
                busy()
                  ? ui.t("Wird angelegt …", "Creating …", "جارٍ الإنشاء …")
                  : ui.t(
                      "Unternehmen anlegen",
                      "Create company",
                      "إنشاء الشركة"
                    )
              }}
            </button>
          </div>
        </form>
      </section>
    }
    <section class="pa-panel">
      <form class="pa-toolbar" (ngSubmit)="load(1)">
        <input
          name="search"
          [(ngModel)]="search"
          [placeholder]="
            ui.t(
              'Firma, Arbeitsbereich oder E-Mail suchen …',
              'Search company, workspace or email …',
              'ابحث عن شركة أو مساحة عمل أو بريد …'
            )
          "
          [attr.aria-label]="
            ui.t('Unternehmen suchen', 'Search companies', 'البحث عن شركة')
          "
        /><select
          name="status"
          [(ngModel)]="status"
          [attr.aria-label]="ui.t('Status', 'Status', 'الحالة')"
        >
          <option value="">
            {{
              ui.t("Alle Firmenstatus", "All company statuses", "جميع الحالات")
            }}
          </option>
          <option value="active">{{ ui.state("active") }}</option>
          <option value="suspended">{{ ui.state("suspended") }}</option>
          <option value="pending">{{ ui.state("pending") }}</option></select
        ><button class="pa-secondary" [disabled]="loading()">
          {{ ui.t("Suchen", "Search", "بحث") }}
        </button>
      </form>
      <div class="pa-table-wrap">
        <table>
          <thead>
            <tr>
              <th>{{ ui.t("UNTERNEHMEN", "COMPANY", "الشركة") }}</th>
              <th>{{ ui.t("ARBEITSBEREICH", "WORKSPACE", "مساحة العمل") }}</th>
              <th>{{ ui.t("ZUGANG", "ACCESS", "الوصول") }}</th>
              <th>
                {{ ui.t("TARIF / ENDE", "PLAN / END", "الخطة / النهاية") }}
              </th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            @for (c of companies(); track c.id) {
              <tr>
                <td>
                  <a [routerLink]="['/platform/tenants', c.id]">{{
                    c.organization?.display_name || c.slug
                  }}</a
                  ><small>{{ c.organization?.email }}</small>
                </td>
                <td>
                  {{ c.slug }}<small>{{ c.timezone }}</small>
                </td>
                <td>
                  <span [class]="'pa-badge ' + c.access.state">{{
                    ui.state(c.access.state)
                  }}</span>
                </td>
                <td>
                  {{ c.access.plan_name || "—"
                  }}<small>{{ ui.date(c.access.ends_at) }}</small>
                </td>
                <td>
                  <a
                    [routerLink]="['/platform/tenants', c.id]"
                    [attr.aria-label]="
                      ui.t('Verwalten: ', 'Manage: ', 'إدارة: ') + c.slug
                    "
                    >{{ ui.t("Verwalten", "Manage", "إدارة") }} ↗</a
                  >
                </td>
              </tr>
            } @empty {
              <tr>
                <td colspan="5" class="pa-empty">
                  {{
                    loading()
                      ? ui.t("Wird geladen …", "Loading …", "جارٍ التحميل …")
                      : ui.t(
                          "Keine Unternehmen gefunden.",
                          "No companies found.",
                          "لم يتم العثور على شركات."
                        )
                  }}
                </td>
              </tr>
            }
          </tbody>
        </table>
      </div>
      <div class="pa-pagination">
        <span
          >{{ total() }} {{ ui.t("Unternehmen", "companies", "شركات") }} ·
          {{ page() }} / {{ lastPage() }}</span
        >
        <div>
          <button
            class="pa-secondary"
            (click)="load(page() - 1)"
            [disabled]="loading() || page() <= 1"
          >
            ←</button
          ><button
            class="pa-secondary"
            (click)="load(page() + 1)"
            [disabled]="loading() || page() >= lastPage()"
          >
            →
          </button>
        </div>
      </div>
    </section>`,
})
export class PlatformCompaniesComponent {
  readonly ui = inject(PlatformUi);
  private api = inject(ApiService);
  private router = inject(Router);
  readonly companies = signal<Company[]>([]);
  readonly creating = signal(false);
  readonly error = signal("");
  readonly busy = signal(false);
  readonly loading = signal(false);
  readonly page = signal(1);
  readonly lastPage = signal(1);
  readonly total = signal(0);
  search = "";
  status = "";
  draft = {
    display_name: "",
    legal_name: "",
    slug: "",
    organization_email: "",
    owner_name: "",
    owner_email: "",
    owner_password: "",
    locale: "de",
    timezone: "Europe/Berlin",
  };
  constructor() {
    this.load();
  }
  load(page = 1) {
    if (this.loading()) return;
    this.loading.set(true);
    this.error.set("");
    this.api
      .get<
        Page<Company>
      >("/platform/tenants?page=" + page + "&search=" + encodeURIComponent(this.search) + "&status=" + encodeURIComponent(this.status))
      .subscribe({
        next: (r) => {
          this.companies.set(r.data);
          this.page.set(r.meta?.current_page ?? 1);
          this.lastPage.set(r.meta?.last_page ?? 1);
          this.total.set(r.meta?.total ?? r.data.length);
          this.loading.set(false);
        },
        error: (e) => {
          this.error.set(this.ui.error(e));
          this.loading.set(false);
        },
      });
  }
  create(valid: boolean) {
    if (!valid || this.busy()) return;
    this.busy.set(true);
    this.error.set("");
    this.api
      .post<{ data: Company }>("/platform/tenants", this.draft)
      .subscribe({
        next: (r) => {
          this.draft.owner_password = "";
          void this.router.navigate(["/platform/tenants", r.data.id]);
        },
        error: (e) => {
          this.busy.set(false);
          this.error.set(this.ui.error(e));
        },
      });
  }
}
