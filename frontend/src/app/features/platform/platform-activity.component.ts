import { Component, inject, signal } from "@angular/core";
import { JsonPipe } from "@angular/common";
import { ApiService } from "../../core/api/api.service";
import { PlatformUi, Page, Activity } from "./platform-ui.service";
@Component({
  selector: "app-platform-activity",
  imports: [JsonPipe],
  template: `<div class="pa-heading">
      <div>
        <span class="pa-eyebrow">{{
          ui.t("AKTIVITÄTSPROTOKOLL", "ACTIVITY LOG", "سجل النشاط")
        }}</span>
        <h1>
          {{
            ui.t(
              "Jede Änderung zählt.",
              "Every change matters.",
              "كل تغيير مهم."
            )
          }}
        </h1>
        <p>
          {{
            ui.t(
              "Wer hat wann welche Freigabe geändert?",
              "Who changed which setting, and when?",
              "من غيّر الإعدادات ومتى؟"
            )
          }}
          · {{ ui.timezone }}
        </p>
      </div>
      <button class="pa-secondary" [disabled]="loading()" (click)="load(1)">
        {{ ui.t("Aktualisieren", "Refresh", "تحديث") }}
      </button>
    </div>
    @if (error()) {
      <div class="pa-alert" role="alert">{{ error() }}</div>
    }
    <section class="pa-panel">
      <div class="pa-activity">
        @for (a of rows(); track a.id) {
          <article>
            <time>{{ ui.date(a.created_at) }}</time>
            <p>
              <b>{{ a.actor_name || "—" }}</b> · {{ a.action }}
            </p>
            <p>{{ a.metadata["reason"] }}</p>
            <details>
              <summary>
                {{ ui.t("Details ansehen", "View details", "عرض التفاصيل") }}
              </summary>
              <pre>{{ a.metadata | json }}</pre>
            </details>
          </article>
        } @empty {
          <div class="pa-empty">
            {{
              loading()
                ? ui.t("Wird geladen …", "Loading …", "جارٍ التحميل …")
                : ui.t(
                    "Noch keine Plattformaktivitäten.",
                    "No platform activity yet.",
                    "لا يوجد نشاط بعد."
                  )
            }}
          </div>
        }
      </div>
      <div class="pa-pagination">
        <span
          >{{ total() }} {{ ui.t("Einträge", "entries", "سجلات") }} ·
          {{ page() }} / {{ last() }}</span
        >
        <div>
          <button
            class="pa-secondary"
            [disabled]="loading() || page() <= 1"
            (click)="load(page() - 1)"
          >
            ←</button
          ><button
            class="pa-secondary"
            [disabled]="loading() || page() >= last()"
            (click)="load(page() + 1)"
          >
            →
          </button>
        </div>
      </div>
    </section>`,
})
export class PlatformActivityComponent {
  readonly ui = inject(PlatformUi);
  private api = inject(ApiService);
  readonly rows = signal<Activity[]>([]);
  readonly loading = signal(false);
  readonly error = signal("");
  readonly page = signal(1);
  readonly last = signal(1);
  readonly total = signal(0);
  constructor() {
    this.load();
  }
  load(page = 1) {
    if (this.loading()) return;
    this.loading.set(true);
    this.error.set("");
    this.api.get<Page<Activity>>("/platform/activity?page=" + page).subscribe({
      next: (r) => {
        this.rows.set(r.data);
        this.page.set(r.current_page ?? 1);
        this.last.set(r.last_page ?? 1);
        this.total.set(r.total ?? 0);
        this.loading.set(false);
      },
      error: (e) => {
        this.error.set(this.ui.error(e));
        this.loading.set(false);
      },
    });
  }
}
