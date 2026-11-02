import { Component, inject, signal } from "@angular/core";
import { RouterLink } from "@angular/router";
import { ApiService } from "../../core/api/api.service";
import { PlatformUi, Company } from "./platform-ui.service";
interface Overview {
  total: number;
  active: number;
  trials: number;
  legacy: number;
  ending_soon: { id: string; name: string; access: Company["access"] }[];
}

@Component({
  selector: "app-platform-overview",
  imports: [RouterLink],
  template: ` <div class="pa-heading">
      <div>
        <span class="pa-eyebrow">{{
          ui.t("DEIN KONTROLLZENTRUM", "YOUR CONTROL CENTRE", "مركز التحكم")
        }}</span>
        <h1>
          {{
            ui.t("Alles im Blick.", "Everything at a glance.", "كل شيء أمامك.")
          }}
        </h1>
        <p>
          {{
            ui.t(
              "Unternehmen begleiten. Zugänge steuern. Wachstum ermöglichen.",
              "Support companies. Control access. Make room for growth.",
              "تابع الشركات وتحكم بالوصول وادعم النمو."
            )
          }}
        </p>
      </div>
      <a class="pa-primary" routerLink="/platform/tenants"
        >+
        {{
          ui.t("Unternehmen verwalten", "Manage companies", "إدارة الشركات")
        }}</a
      >
    </div>
    @if (error()) {
      <div class="pa-alert" role="alert">
        {{ error() }}
        <button (click)="load()">
          {{ ui.t("Erneut laden", "Retry", "إعادة المحاولة") }}
        </button>
      </div>
    }
    @if (data(); as d) {
      <div class="pa-stats">
        <article>
          <span>{{
            ui.t("Unternehmen gesamt", "Total companies", "جميع الشركات")
          }}</span
          ><strong>{{ d.total }}</strong
          ><small>{{
            ui.t(
              "Getrennte Arbeitsbereiche",
              "Separate workspaces",
              "مساحات عمل منفصلة"
            )
          }}</small>
        </article>
        <article>
          <span>{{
            ui.t(
              "Freigeschaltete Zugänge",
              "Enabled workspaces",
              "مساحات مفعلة"
            )
          }}</span
          ><strong>{{ d.active }}<i class="pa-dot"></i></strong
          ><small>{{
            ui.t(
              "Aktiv inklusive Altbestand",
              "Active including legacy access",
              "نشط مع الوصول السابق"
            )
          }}</small>
        </article>
        <article>
          <span>{{
            ui.t("Kostenlose Testphasen", "Free trials", "تجارب مجانية")
          }}</span
          ><strong>{{ d.trials }}</strong
          ><small>{{
            ui.t(
              "Ohne automatische Kosten",
              "No automatic charges",
              "دون رسوم تلقائية"
            )
          }}</small>
        </article>
        <article>
          <span>{{
            ui.t(
              "Endet in 7 Tagen",
              "Ending within 7 days",
              "تنتهي خلال 7 أيام"
            )
          }}</span
          ><strong>{{ d.ending_soon.length }}</strong
          ><small>{{
            ui.t(
              "Jetzt Verlängerung besprechen",
              "Discuss an extension now",
              "ناقش التمديد الآن"
            )
          }}</small>
        </article>
      </div>
      <section class="pa-hero">
        <div>
          <span class="pa-eyebrow">{{
            ui.t("DU ENTSCHEIDEST", "YOU ARE IN CONTROL", "أنت صاحب القرار")
          }}</span>
          <h2>
            {{
              ui.t(
                "Der passende Zugang.
Für jedes Unternehmen.",
                "The right access.
For every company.",
                "الوصول المناسب.
لكل شركة."
              )
            }}
          </h2>
          <p>
            {{
              ui.t(
                "Module, einzelne Funktionen und Laufzeiten individuell festlegen. Mit 14–30 Tagen kostenlosem Testen beginnen.",
                "Choose modules, individual features and access periods. Start with a 14–30 day free trial.",
                "حدد الوحدات والوظائف والمدة لكل شركة. ابدأ بتجربة مجانية من 14 إلى 30 يوماً."
              )
            }}
          </p>
          <a routerLink="/platform/plans"
            >{{
              ui.t("Tarife gestalten", "Design your plans", "تصميم الخطط")
            }}
            ↗</a
          >
        </div>
        <div class="pa-orbit" aria-hidden="true">
          <span>CRM</span><span>FINANCE</span><span>SALES</span
          ><span>INVENTORY</span><b>m.</b>
        </div>
      </section>
      <div class="pa-two-col">
        <section class="pa-panel">
          <div class="pa-panel-head">
            <div>
              <h2>
                {{
                  ui.t(
                    "Anstehende Verlängerungen",
                    "Upcoming renewals",
                    "تجديدات قادمة"
                  )
                }}
              </h2>
              <p>
                {{ ui.t("Zeiten in", "Times in", "الأوقات حسب") }}
                {{ ui.timezone }}
              </p>
            </div>
            <span class="pa-count">{{ d.ending_soon.length }}</span>
          </div>
          @for (c of d.ending_soon; track c.id) {
            <a class="pa-company-row" [routerLink]="['/platform/tenants', c.id]"
              ><span class="pa-company-icon">{{ c.name.slice(0, 1) }}</span
              ><span
                ><b>{{ c.name }}</b
                ><small
                  >{{ c.access.plan_name }} ·
                  {{ ui.date(c.access.ends_at) }}</small
                ></span
              ><span class="pa-badge warning"
                >{{ c.access.days_remaining }}
                {{ ui.t("Tage", "days", "أيام") }}</span
              ><span>↗</span></a
            >
          } @empty {
            <div class="pa-empty">
              <span>✓</span>
              <h3>
                {{
                  ui.t(
                    "Kein Ablauf in Sicht",
                    "No upcoming expirations",
                    "لا توجد اشتراكات قاربت الانتهاء"
                  )
                }}
              </h3>
              <p>
                {{
                  ui.t(
                    "Hier erscheinen Zugänge, die innerhalb von sieben Tagen enden.",
                    "Workspaces ending within seven days will appear here.",
                    "ستظهر هنا الاشتراكات التي تنتهي خلال سبعة أيام."
                  )
                }}
              </p>
            </div>
          }
        </section>
        <section class="pa-panel pa-guide">
          <h2>{{ ui.t("Klar geregelt", "Clear rules", "قواعد واضحة") }}</h2>
          <div>
            <b>01</b>
            <p>
              <strong>{{
                ui.t(
                  "Testen ohne Folgekosten",
                  "Trials without follow-up charges",
                  "تجارب بدون رسوم لاحقة"
                )
              }}</strong
              >{{
                ui.t(
                  "Die Freischaltung endet exakt zum festgelegten Zeitpunkt.",
                  "Access ends at the exact time you set.",
                  "ينتهي الوصول في الوقت المحدد تماماً."
                )
              }}
            </p>
          </div>
          <div>
            <b>02</b>
            <p>
              <strong>{{
                ui.t(
                  "Daten bleiben erhalten",
                  "Data stays safe",
                  "تبقى البيانات محفوظة"
                )
              }}</strong
              >{{
                ui.t(
                  "Sperren und Pausieren löschen keine Firmendaten.",
                  "Suspending or pausing does not delete company data.",
                  "الحظر والإيقاف المؤقت لا يحذفان بيانات الشركة."
                )
              }}
            </p>
          </div>
          <div>
            <b>03</b>
            <p>
              <strong>{{
                ui.t(
                  "Änderungen nachvollziehen",
                  "Every change is traceable",
                  "كل تغيير قابل للتتبع"
                )
              }}</strong
              >{{
                ui.t(
                  "Freigaben und Tarifänderungen werden protokolliert.",
                  "Access and plan changes are recorded in the log.",
                  "يتم تسجيل تغييرات الوصول والخطط."
                )
              }}
            </p>
          </div>
          <a routerLink="/platform/activity"
            >{{ ui.t("Protokoll ansehen", "View activity", "عرض السجل") }} →</a
          >
        </section>
      </div>
      @if (d.legacy) {
        <p class="pa-note">
          {{ d.legacy }}
          {{
            ui.t(
              "bestehende Unternehmen nutzen den gekennzeichneten Altbestand. Erst eine bewusste Tarifzuweisung aktiviert die Laufzeitkontrolle.",
              "existing companies have labelled legacy access. Explicitly assigning a subscription enables time limits.",
              "شركات لديها وصول سابق موضح. تعيين اشتراك يفعل تحديد المدة."
            )
          }}
        </p>
      }
    } @else if (!error()) {
      <div class="pa-empty" aria-live="polite">
        {{
          ui.t(
            "Übersicht wird geladen …",
            "Loading overview …",
            "تحميل النظرة العامة …"
          )
        }}
      </div>
    }`,
})
export class PlatformOverviewComponent {
  readonly ui = inject(PlatformUi);
  private api = inject(ApiService);
  readonly error = signal("");
  readonly data = signal<Overview | null>(null);
  constructor() {
    this.load();
  }
  load() {
    this.error.set("");
    this.api.get<{ data: Overview }>("/platform/overview").subscribe({
      next: (r) => this.data.set(r.data),
      error: (e) => this.error.set(this.ui.error(e)),
    });
  }
}
