import { Component, inject, signal } from "@angular/core";
import { FormsModule } from "@angular/forms";
import { forkJoin } from "rxjs";
import { ApiService } from "../../core/api/api.service";
import { PlatformUi, Plan, Catalog } from "./platform-ui.service";

@Component({
  selector: "app-platform-tariffs",
  imports: [FormsModule],
  template: ` <div class="pa-heading">
      <div>
        <span class="pa-eyebrow">{{
          ui.t("TARIFE & TESTPHASEN", "PLANS & TRIALS", "الخطط والتجارب")
        }}</span>
        <h1>
          {{
            ui.t(
              "Dein Angebot. Deine Regeln.",
              "Your offer. Your rules.",
              "عرضك وقواعدك."
            )
          }}
        </h1>
        <p>
          {{
            ui.t(
              "Leistungen zusammenstellen, Grenzen festlegen und kostenloses Testen ermöglichen.",
              "Combine features, set limits and offer free trials.",
              "اجمع المزايا وحدد الحدود وأتح تجارب مجانية."
            )
          }}
        </p>
      </div>
      <button class="pa-primary" (click)="newPlan()">
        + {{ ui.t("Neuer Tarif", "New plan", "خطة جديدة") }}
      </button>
    </div>
    @if (error()) {
      <div class="pa-alert" role="alert">{{ error() }}</div>
    }
    @if (success()) {
      <div class="pa-success" role="status">{{ success() }}</div>
    }
    <p class="pa-note">
      {{
        ui.t(
          "Tarifänderungen gelten für neue Zuweisungen. Bereits zugewiesene Abonnements behalten ihre Leistungen und Preise. Ein deaktivierter Tarif ist für neue Zuweisungen nicht verfügbar.",
          "Plan edits apply to new assignments. Existing subscriptions retain their benefits and prices. An inactive plan cannot be newly assigned.",
          "تعديلات الخطط تسري على التعيينات الجديدة. الاشتراكات الحالية تحتفظ بمزاياها وأسعارها. لا يمكن تعيين خطة معطلة."
        )
      }}
    </p>
    @if (editing()) {
      <section class="pa-panel">
        <div class="pa-panel-head">
          <h2>
            {{
              editingId
                ? ui.t("Tarif bearbeiten", "Edit plan", "تعديل الخطة")
                : ui.t("Tarif anlegen", "Create plan", "إنشاء خطة")
            }}
          </h2>
          <button
            class="pa-link"
            [disabled]="busy()"
            (click)="editing.set(false)"
          >
            {{ ui.t("Schließen", "Close", "إغلاق") }} ×
          </button>
        </div>
        <form class="pa-form" #f="ngForm" (ngSubmit)="save(f.valid === true)">
          <label
            >{{ ui.t("Tarifname", "Plan name", "اسم الخطة")
            }}<input
              name="name"
              [(ngModel)]="draft.name"
              required
              maxlength="150" /></label
          ><label
            >{{ ui.t("Interne Kennung", "Internal code", "المعرّف الداخلي")
            }}<input
              name="code"
              [(ngModel)]="draft.code"
              [disabled]="!!editingId"
              required
              pattern="[a-zA-Z0-9_-]+"
              maxlength="100"
          /></label>
          <label class="pa-full"
            >{{ ui.t("Beschreibung", "Description", "الوصف")
            }}<textarea
              name="description"
              [(ngModel)]="draft.description"
              rows="2"
              maxlength="2000"
            ></textarea>
          </label>
          <label
            >{{ ui.t("Monatspreis", "Monthly price", "السعر الشهري")
            }}<input
              name="monthly_price"
              type="number"
              [(ngModel)]="draft.monthly_price"
              required
              min="0"
              step="0.01" /></label
          ><label
            >{{ ui.t("Jahrespreis", "Annual price", "السعر السنوي")
            }}<input
              name="annual_price"
              type="number"
              [(ngModel)]="draft.annual_price"
              required
              min="0"
              step="0.01"
          /></label>
          <label
            >{{ ui.t("Währung", "Currency", "العملة")
            }}<select
              name="currency_code"
              [(ngModel)]="draft.currency_code"
              required
            >
              <option value="">
                {{ ui.t("Bitte wählen", "Choose", "اختر") }}
              </option>
              @for (c of currencies(); track c.code) {
                <option [value]="c.code">{{ c.code }} · {{ c.name }}</option>
              }
            </select></label
          ><label
            >{{
              ui.t(
                "Kostenlose Testtage (Standard)",
                "Default free trial days",
                "أيام التجربة المجانية الافتراضية"
              )
            }}<input
              name="trial_days"
              type="number"
              [(ngModel)]="draft.trial_days"
              required
              min="14"
              max="30"
          /></label>
          <label
            >{{
              ui.t(
                "Maximale Benutzer",
                "Maximum users",
                "الحد الأقصى للمستخدمين"
              )
            }}<input
              name="users_limit"
              type="number"
              [(ngModel)]="draft.users_limit"
              min="1"
              max="1000000"
            /><small>{{
              ui.t(
                "Leer = unbegrenzt. Inhaber zählt mit.",
                "Blank = unlimited. Includes the owner.",
                "فارغ = غير محدود. المالك مشمول."
              )
            }}</small></label
          ><label
            >{{
              ui.t(
                "Maximale Standorte",
                "Maximum branches",
                "الحد الأقصى للفروع"
              )
            }}<input
              name="branches_limit"
              type="number"
              [(ngModel)]="draft.branches_limit"
              min="1"
              max="1000000"
            /><small>{{
              ui.t(
                "Leer = unbegrenzt.",
                "Blank = unlimited.",
                "فارغ = غير محدود."
              )
            }}</small></label
          >
          <div class="pa-full">
            <h3>
              {{
                ui.t(
                  "Enthaltene Module",
                  "Included modules",
                  "الوحدات المشمولة"
                )
              }}
            </h3>
            <div class="pa-actions">
              @for (m of modules; track m) {
                <label class="pa-switch-row"
                  ><input
                    type="checkbox"
                    [name]="m"
                    [ngModel]="draft.modules.includes(m)"
                    (ngModelChange)="toggleModule(m, $event)"
                  />{{ ui.module(m) }}</label
                >
              }
            </div>
          </div>
          <label class="pa-full"
            ><span
              ><input
                type="checkbox"
                name="is_active"
                [(ngModel)]="draft.is_active"
              />
              {{
                ui.t(
                  "Für neue Zuweisungen verfügbar",
                  "Available for new assignments",
                  "متاحة للتعيينات الجديدة"
                )
              }}</span
            ></label
          >
          <p class="pa-full pa-note">
            {{
              ui.t(
                "Preise dienen der Tarifverwaltung. Die Plattform zieht keine Zahlungen ein und erstellt keine automatischen Rechnungen für diese Abonnements.",
                "Prices are used for plan management. The platform does not collect payments or automatically invoice these subscriptions.",
                "الأسعار لإدارة الخطط. المنصة لا تسحب الدفعات ولا تنشئ فواتير تلقائية لهذه الاشتراكات."
              )
            }}
          </p>
          <div class="pa-full pa-actions">
            <button class="pa-primary" [disabled]="busy() || !f.valid">
              {{
                busy()
                  ? ui.t("Wird gespeichert …", "Saving …", "جارٍ الحفظ …")
                  : ui.t("Tarif speichern", "Save plan", "حفظ الخطة")
              }}</button
            ><button
              type="button"
              class="pa-secondary"
              [disabled]="busy()"
              (click)="editing.set(false)"
            >
              {{ ui.t("Abbrechen", "Cancel", "إلغاء") }}
            </button>
          </div>
        </form>
      </section>
    }
    <div class="pa-plan-grid">
      @for (p of plans(); track p.public_id) {
        <section class="pa-panel pa-plan">
          <div class="pa-panel-head">
            <span class="pa-eyebrow">{{ p.code }}</span
            ><span
              [class]="'pa-badge ' + (p.is_active ? 'active' : 'suspended')"
              >{{
                p.is_active
                  ? ui.t("Verfügbar", "Available", "متاحة")
                  : ui.t("Deaktiviert", "Inactive", "معطلة")
              }}</span
            >
          </div>
          <h2>{{ p.name }}</h2>
          <p>
            {{
              p.description ||
                ui.t(
                  "Individueller Unternehmenstarif",
                  "A plan for your business",
                  "خطة لشركتك"
                )
            }}
          </p>
          <div class="pa-price">
            {{ p.monthly_price }}
            <small
              >{{ p.currency_code }} /
              {{ ui.t("Monat", "month", "شهر") }}</small
            >
          </div>
          <p>
            {{ p.annual_price }} {{ p.currency_code }} /
            {{ ui.t("Jahr", "year", "سنة") }}
          </p>
          <div class="pa-divider"></div>
          <div class="pa-plan-list">
            <span
              >{{ p.trial_days }}
              {{
                ui.t(
                  "Tage kostenlos testen",
                  "day free trial",
                  "يوماً للتجربة المجانية"
                )
              }}</span
            ><span
              >{{ p.users_limit ?? "∞" }}
              {{ ui.t("Benutzer", "users", "مستخدمون") }}</span
            ><span
              >{{ p.branches_limit ?? "∞" }}
              {{ ui.t("Standorte", "branches", "فروع") }}</span
            >
            @for (m of p.modules; track m) {
              <span>{{ ui.module(m) }}</span>
            }
          </div>
          <button class="pa-secondary" [disabled]="busy()" (click)="edit(p)">
            {{ ui.t("Tarif bearbeiten", "Edit plan", "تعديل الخطة") }} ↗
          </button>
        </section>
      } @empty {
        <section class="pa-panel pa-empty">
          {{
            loading()
              ? ui.t(
                  "Tarife werden geladen …",
                  "Loading plans …",
                  "تحميل الخطط …"
                )
              : ui.t(
                  "Noch keine Tarife. Lege dein erstes Angebot an.",
                  "No plans yet. Create your first offer.",
                  "لا توجد خطط بعد. أنشئ عرضك الأول."
                )
          }}
        </section>
      }
    </div>`,
})
export class PlatformTariffsComponent {
  readonly ui = inject(PlatformUi);
  private api = inject(ApiService);
  readonly plans = signal<Plan[]>([]);
  readonly currencies = signal<Catalog["currencies"]>([]);
  readonly editing = signal(false);
  readonly busy = signal(false);
  readonly loading = signal(false);
  readonly error = signal("");
  readonly success = signal("");
  readonly modules = ["crm", "sales", "inventory", "finance"];
  editingId = "";
  draft = this.blank();
  blank() {
    return {
      name: "",
      code: "",
      description: "",
      monthly_price: 0 as number | string,
      annual_price: 0 as number | string,
      currency_code: "EUR",
      trial_days: 14,
      users_limit: null as number | null,
      branches_limit: null as number | null,
      modules: [...this.modules],
      is_active: true,
      version: 1,
    };
  }
  constructor() {
    this.load();
  }
  load() {
    this.loading.set(true);
    forkJoin({
      plans: this.api.get<{ data: Plan[] }>("/platform/plans"),
      catalog: this.api.get<{ data: Catalog }>("/platform/catalog"),
    }).subscribe({
      next: (r) => {
        this.plans.set(r.plans.data);
        this.currencies.set(r.catalog.data.currencies);
        this.loading.set(false);
      },
      error: (e) => {
        this.error.set(this.ui.error(e));
        this.loading.set(false);
      },
    });
  }
  newPlan() {
    if (this.busy()) return;
    this.editingId = "";
    this.draft = this.blank();
    this.editing.set(true);
    this.error.set("");
    this.success.set("");
  }
  edit(p: Plan) {
    if (this.busy()) return;
    this.editingId = p.public_id;
    this.draft = {
      ...this.blank(),
      ...p,
      description: p.description ?? "",
      modules: [...(p.modules ?? [])],
    };
    this.editing.set(true);
    this.error.set("");
    this.success.set("");
    window.scrollTo({ top: 0, behavior: "smooth" });
  }
  toggleModule(code: string, enabled: boolean) {
    this.draft.modules = enabled
      ? [...new Set([...this.draft.modules, code])]
      : this.draft.modules.filter((m) => m !== code);
  }
  save(valid: boolean) {
    if (!valid || this.busy()) return;
    const { version, code, ...data } = this.draft;
    this.busy.set(true);
    this.error.set("");
    const req = this.editingId
      ? this.api.put("/platform/plans/" + this.editingId, { ...data, version })
      : this.api.post("/platform/plans", { ...data, code });
    req.subscribe({
      next: () => {
        this.busy.set(false);
        this.editing.set(false);
        this.success.set(
          this.ui.t(
            "Tarif gespeichert. Bestehende Abonnements behalten ihre Leistungen.",
            "Plan saved. Existing subscriptions retain their benefits.",
            "تم حفظ الخطة. الاشتراكات الحالية تحتفظ بمزاياها.",
          ),
        );
        this.load();
      },
      error: (e) => {
        this.busy.set(false);
        this.error.set(this.ui.error(e));
        if (e.status === 409) {
          this.editing.set(false);
          this.load();
        }
      },
    });
  }
}
