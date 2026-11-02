import { Component, computed, effect, inject, signal } from "@angular/core";
import { FormsModule } from "@angular/forms";
import { ActivatedRoute, RouterLink } from "@angular/router";
import { forkJoin } from "rxjs";
import { ApiService } from "../../core/api/api.service";
import {
  PlatformUi,
  Company,
  Plan,
  Catalog,
  License,
  Activity,
  Page,
} from "./platform-ui.service";

export function localDateInput(date: Date): string {
  return new Date(date.getTime() - date.getTimezoneOffset() * 60000)
    .toISOString()
    .slice(0, 16);
}
export function utcTimestamp(value: string): string {
  const d = new Date(value);
  if (!Number.isFinite(d.getTime())) throw new Error("Invalid date");
  return d.toISOString().slice(0, 19) + "+00:00";
}

@Component({
  selector: "app-platform-company",
  imports: [FormsModule, RouterLink],
  templateUrl: "./platform-company.component.html",
})
export class PlatformCompanyComponent {
  readonly ui = inject(PlatformUi);
  private api = inject(ApiService);
  private route = inject(ActivatedRoute);
  private id = this.route.snapshot.paramMap.get("id")!;
  readonly company = signal<Company | null>(null);
  readonly plans = signal<Plan[]>([]);
  readonly catalog = signal<Catalog | null>(null);
  readonly activity = signal<Activity[]>([]);
  readonly activityPage = signal(1);
  readonly activityLast = signal(1);
  readonly tab = signal("access");
  readonly busy = signal(false);
  readonly error = signal("");
  readonly success = signal("");
  readonly loading = signal(false);
  readonly pending = signal<{
    title: string;
    payload: Record<string, unknown>;
  } | null>(null);
  reason = "";
  featureSearch = "";
  readonly groups = computed(() => [
    ...new Set(this.catalog()?.permissions.map((p) => p.module_code) ?? []),
  ]);
  assignment = {
    plan_id: "",
    kind: "trial",
    trial_days: 14,
    starts_at: localDateInput(new Date()),
    ends_at: localDateInput(new Date(Date.now() + 30 * 86400000)),
  };
  private retryKey = "";
  private retryFingerprint = "";
  private previousFocus: HTMLElement | null = null;
  constructor() {
    this.load();
    effect(() => {
      if (this.pending()) {
        this.previousFocus = document.activeElement as HTMLElement;
        queueMicrotask(() =>
          document
            .querySelector<HTMLTextAreaElement>(".pa-dialog textarea")
            ?.focus(),
        );
      } else {
        queueMicrotask(() => this.previousFocus?.focus());
      }
    });
  }
  trapFocus(event: KeyboardEvent) {
    if (event.key !== "Tab") return;
    const dialog = event.currentTarget as HTMLElement;
    const nodes = Array.from(
      dialog.querySelectorAll<HTMLElement>(
        "textarea,button:not([disabled]),input,select",
      ),
    );
    const first = nodes[0],
      last = nodes[nodes.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last?.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first?.focus();
    }
  }
  load() {
    this.loading.set(true);
    forkJoin({
      company: this.api.get<{ data: Company }>(
        "/platform/tenants/" + this.id + "/access",
      ),
      plans: this.api.get<{ data: Plan[] }>("/platform/plans"),
      catalog: this.api.get<{ data: Catalog }>("/platform/catalog"),
    }).subscribe({
      next: (r) => {
        this.company.set(r.company.data);
        this.plans.set(r.plans.data);
        this.catalog.set(r.catalog.data);
        if (!this.assignment.plan_id)
          this.selectPlan(
            r.plans.data.find((p) => p.is_active)?.public_id ?? "",
          );
        this.loading.set(false);
        this.loadActivity();
      },
      error: (e) => {
        this.error.set(this.ui.error(e));
        this.loading.set(false);
      },
    });
  }
  loadActivity(page = 1) {
    this.api
      .get<
        Page<Activity>
      >("/platform/activity?tenant=" + this.id + "&page=" + page)
      .subscribe({
        next: (r) => {
          this.activity.set(r.data);
          this.activityPage.set(r.current_page ?? 1);
          this.activityLast.set(r.last_page ?? 1);
        },
        error: (e) => this.error.set(this.ui.error(e)),
      });
  }
  selectPlan(id: string) {
    this.assignment.plan_id = id;
    this.assignment.trial_days =
      this.plans().find((p) => p.public_id === id)?.trial_days ?? 14;
  }
  plan() {
    return this.plans().find((p) => p.public_id === this.assignment.plan_id);
  }
  permissions(group: string) {
    const term = this.featureSearch.toLowerCase();
    return (
      this.catalog()?.permissions.filter(
        (p) =>
          p.module_code === group &&
          (!term ||
            (this.ui.permission(p.code) + " " + p.name + " " + p.code)
              .toLowerCase()
              .includes(term)),
      ) ?? []
    );
  }
  override(code: string) {
    const v = this.company()?.module_overrides?.[code];
    return v === true ? "on" : v === false ? "off" : "inherit";
  }
  moduleChange(code: string, mode: string, select: HTMLSelectElement) {
    select.value = this.override(code);
    this.ask(
      this.ui.module(code) +
        " · " +
        this.ui.t("Freigabe ändern", "Change access", "تغيير الوصول") +
        " → " +
        this.modeLabel(mode),
      { action: "module", code, mode },
    );
  }
  modeLabel(mode: string) {
    return mode === "on"
      ? this.ui.t("Freigeben", "Enable", "تفعيل")
      : mode === "off"
        ? this.ui.t("Sperren", "Block", "حظر")
        : this.ui.t("Tarif übernehmen", "Use plan", "حسب الخطة");
  }
  ask(title: string, payload: Record<string, unknown>) {
    if (this.busy()) return;
    this.reason = "";
    this.pending.set({ title, payload });
    this.error.set("");
    this.success.set("");
  }
  accessChange() {
    const c = this.company()!;
    const status = c.status === "active" ? "suspended" : "active";
    this.ask(
      status === "suspended"
        ? this.ui.t(
            "Unternehmenszugang sperren",
            "Suspend company access",
            "حظر وصول الشركة",
          )
        : this.ui.t(
            "Unternehmenszugang freigeben",
            "Enable company access",
            "تفعيل وصول الشركة",
          ),
      { action: "access", status },
    );
  }
  permissionChange(code: string) {
    const enabled =
      this.company()?.access.blocked_permissions?.includes(code) ?? false;
    this.ask(code + " → " + this.modeLabel(enabled ? "on" : "off"), {
      action: "permission",
      code,
      enabled,
    });
  }
  licenseChange(s: License, status: string) {
    this.ask(
      s.plan_snapshot?.name +
        " · " +
        (status === "resumed"
          ? this.ui.t("Fortsetzen", "Resume", "استئناف")
          : this.ui.state(status)),
      { action: "subscription_status", subscription_id: s.public_id, status },
    );
  }
  licenseState(s: License) {
    if (!s.plan_snapshot || !s.ends_at) return "legacy";
    if (s.status === "cancelled") return "cancelled";
    if (new Date(s.ends_at) <= new Date()) return "expired";
    if (new Date(s.starts_at) > new Date()) return "scheduled";
    return s.status;
  }
  changeable(s: License) {
    return (
      !!s.plan_snapshot &&
      !!s.ends_at &&
      s.status !== "cancelled" &&
      new Date(s.ends_at) > new Date()
    );
  }
  assign(valid: boolean) {
    if (!valid || this.busy()) return;
    const a = this.assignment;
    try {
      const start = utcTimestamp(a.starts_at);
      const end =
        a.kind === "trial"
          ? new Date(
              new Date(start).getTime() + a.trial_days * 86400000,
            ).toISOString()
          : utcTimestamp(a.ends_at);
      if (new Date(end) <= new Date(start) || new Date(end) <= new Date())
        throw new Error("date");
      if (a.kind === "trial" && (a.trial_days < 14 || a.trial_days > 30))
        throw new Error("trial");
      this.ask(
        this.ui.t(
          "Zeitraum freischalten",
          "Activate access period",
          "تفعيل الفترة",
        ) +
          " · " +
          this.plan()?.name +
          " · " +
          this.ui.date(start) +
          " → " +
          this.ui.date(end),
        {
          action: "subscription",
          plan_id: a.plan_id,
          kind: a.kind,
          starts_at: start,
          ...(a.kind === "trial"
            ? { trial_days: a.trial_days }
            : { ends_at: end }),
        },
      );
    } catch {
      this.error.set(
        this.ui.t(
          "Bitte gültige Daten wählen: Ende nach Beginn und in der Zukunft, Testphase 14–30 Tage.",
          "Choose valid dates: the end must follow the start and be in the future; trials are 14–30 days.",
          "اختر تواريخ صالحة: النهاية بعد البداية وفي المستقبل والتجربة 14–30 يوماً.",
        ),
      );
    }
  }
  confirm() {
    const pending = this.pending();
    if (!pending || this.busy() || !this.reason.trim()) return;
    let payload: Record<string, unknown> = {
      ...pending.payload,
      reason: this.reason.trim(),
    };
    if (payload["action"] === "subscription") {
      const fingerprint = JSON.stringify(payload);
      if (fingerprint !== this.retryFingerprint) {
        this.retryFingerprint = fingerprint;
        this.retryKey = crypto.randomUUID();
      }
      payload = { ...payload, request_key: this.retryKey };
    }
    this.error.set("");
    this.busy.set(true);
    this.api
      .post<{
        data: Company;
      }>("/platform/tenants/" + this.id + "/access", {
        ...payload,
        version: this.company()!.version,
      })
      .subscribe({
        next: (r) => {
          this.company.set(r.data);
          this.busy.set(false);
          this.pending.set(null);
          this.success.set(
            this.ui.t(
              "Änderung gespeichert und protokolliert.",
              "Change saved and recorded.",
              "تم حفظ التغيير وتسجيله.",
            ),
          );
          this.retryFingerprint = "";
          this.loadActivity();
        },
        error: (e) => {
          this.busy.set(false);
          this.error.set(this.ui.error(e));
          if (e.status === 409) {
            this.pending.set(null);
            this.load();
          }
        },
      });
  }
}
