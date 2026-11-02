import { Injectable, inject } from "@angular/core";
import { LocaleService } from "../../core/i18n/locale.service";
import { HttpErrorResponse } from "@angular/common/http";

export interface Plan {
  public_id: string;
  name: string;
  code: string;
  description: string | null;
  monthly_price: string;
  annual_price: string;
  currency_code: string;
  is_active: boolean;
  modules: string[];
  trial_days: number;
  users_limit: number | null;
  branches_limit: number | null;
  version: number;
}
export interface Access {
  allowed: boolean;
  state: string;
  plan_name: string | null;
  starts_at: string | null;
  ends_at: string | null;
  days_remaining: number | null;
  modules?: Record<string, boolean>;
  blocked_permissions?: string[];
}
export interface Company {
  id: string;
  slug: string;
  status: string;
  version: number;
  default_locale: string;
  timezone: string;
  organization?: {
    display_name: string;
    legal_name: string;
    email: string;
    phone?: string;
    address?: string;
  };
  access: Access;
  module_overrides?: Record<string, boolean>;
  usage?: { users: number; branches: number };
  subscriptions?: License[];
}
export interface License {
  public_id: string;
  status: string;
  kind: string;
  starts_at: string;
  ends_at: string | null;
  reason: string | null;
  plan_snapshot: {
    name: string;
    modules: string[];
    users_limit: number | null;
    branches_limit: number | null;
    currency_code: string;
    monthly_price: string;
    annual_price: string;
  } | null;
}
export interface Catalog {
  modules: {
    code: string;
    name: string;
    description: string;
    is_active: boolean;
  }[];
  permissions: { code: string; name: string; module_code: string }[];
  currencies: { code: string; name: string }[];
}
export interface Page<T> {
  data: T[];
  meta?: { current_page: number; last_page: number; total: number };
  current_page?: number;
  last_page?: number;
  total?: number;
}
export interface Activity {
  id: number;
  action: string;
  actor_name: string;
  created_at: string;
  metadata: Record<string, unknown>;
}

@Injectable({ providedIn: "root" })
export class PlatformUi {
  readonly locale = inject(LocaleService);
  t(de: string, en: string, ar: string) {
    return this.locale.t(en, ar, de);
  }
  date(value: string | null | undefined) {
    return value
      ? new Intl.DateTimeFormat(this.locale.locale(), {
          dateStyle: "medium",
          timeStyle: "short",
        }).format(new Date(value))
      : "—";
  }
  timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
  moduleList(codes: string[]) {
    return codes.map((code) => this.module(code)).join(" · ");
  }
  description(code: string) {
    const descriptions: Record<string, [string, string, string]> = {
      crm: [
        "Kunden, Kontakte und Verkaufschancen.",
        "Customers, contacts and opportunities.",
        "العملاء وجهات الاتصال والفرص.",
      ],
      sales: [
        "Angebote, Rechnungen und Zahlungen.",
        "Quotations, invoices and payments.",
        "العروض والفواتير والدفعات.",
      ],
      inventory: [
        "Artikel, Lagerbestände und Einkauf.",
        "Products, stock and purchasing.",
        "الأصناف والمخزون والمشتريات.",
      ],
      finance: [
        "Konten, Buchungen und Finanzberichte.",
        "Accounts, entries and financial reports.",
        "الحسابات والقيود والتقارير المالية.",
      ],
    };
    const v = descriptions[code];
    return v ? this.t(...v) : "";
  }
  permission(code: string) {
    const parts = code.split(".");
    const labels: Record<string, [string, string, string]> = {
      organization: ["Unternehmen", "Organization", "الشركة"],
      branches: ["Standorte", "Branches", "الفروع"],
      users: ["Benutzer", "Users", "المستخدمون"],
      roles: ["Rollen", "Roles", "الأدوار"],
      modules: ["Module", "Modules", "الوحدات"],
      audit: ["Protokoll", "Audit log", "السجل"],
      catalog: ["Artikelkatalog", "Catalog", "كتالوج الأصناف"],
      purchasing: ["Einkauf", "Purchasing", "المشتريات"],
      customers: ["Kunden", "Customers", "العملاء"],
      leads: ["Interessenten", "Leads", "العملاء المحتملون"],
      notes: ["Notizen", "Notes", "الملاحظات"],
      activities: ["Aktivitäten", "Activities", "الأنشطة"],
      tags: ["Kategorien", "Tags", "الوسوم"],
      opportunities: ["Verkaufschancen", "Opportunities", "الفرص"],
      tickets: ["Serviceanfragen", "Tickets", "طلبات الخدمة"],
      reports: ["Berichte", "Reports", "التقارير"],
      payments: ["Zahlungen", "Payments", "الدفعات"],
      view: ["ansehen", "view", "عرض"],
      create: ["anlegen", "create", "إنشاء"],
      update: ["bearbeiten", "edit", "تعديل"],
      delete: ["löschen", "delete", "حذف"],
      manage: ["verwalten", "manage", "إدارة"],
      convert: ["umwandeln", "convert", "تحويل"],
      import: ["importieren", "import", "استيراد"],
      export: ["exportieren", "export", "تصدير"],
      post: ["buchen", "post entries", "ترحيل القيود"],
      reconcile: ["abgleichen", "reconcile", "تسوية"],
      close: ["Periode abschließen", "close period", "إغلاق الفترة"],
      approve: ["freigeben", "approve", "اعتماد"],
      void: ["stornieren", "void", "إلغاء"],
    };
    return parts
      .map((p) => (labels[p] ? this.t(...labels[p]) : this.module(p)))
      .join(" · ");
  }
  state(code: string) {
    const labels: Record<string, [string, string, string]> = {
      active: ["Aktiv", "Active", "نشط"],
      trial: ["Testphase", "Free trial", "تجربة مجانية"],
      trialing: ["Testphase", "Free trial", "تجربة مجانية"],
      paused: ["Pausiert", "Paused", "متوقف مؤقتاً"],
      suspended: ["Gesperrt", "Suspended", "محظور"],
      pending: ["Ausstehend", "Pending", "قيد الانتظار"],
      expired: ["Abgelaufen", "Expired", "منتهي"],
      cancelled: ["Beendet", "Cancelled", "ملغى"],
      scheduled: ["Geplant", "Scheduled", "مجدول"],
      unassigned: ["Ohne Tarif", "No subscription", "بدون اشتراك"],
      legacy: ["Altbestand", "Legacy access", "وصول سابق"],
    };
    const v = labels[code];
    return v ? this.t(...v) : code;
  }
  module(code: string) {
    const names: Record<string, [string, string, string]> = {
      crm: ["Kunden & CRM", "Customers & CRM", "العملاء والعلاقات"],
      sales: ["Verkauf", "Sales", "المبيعات"],
      inventory: [
        "Lager & Einkauf",
        "Inventory & purchasing",
        "المخزون والمشتريات",
      ],
      finance: ["Finanzen", "Finance", "المالية"],
    };
    const v = names[code];
    return v ? this.t(...v) : code;
  }
  error(e: HttpErrorResponse) {
    return e.status === 409
      ? this.t(
          "Die Daten wurden inzwischen geändert. Die Ansicht wird aktualisiert. Bitte erneut prüfen.",
          "The data changed. Reloading the current version; review before saving again.",
          "تغيرت البيانات. يتم تحميل النسخة الحالية، راجع التغيير قبل الحفظ مجدداً.",
        )
      : e.status === 0
        ? this.t(
            "Der lokale Dienst ist nicht erreichbar.",
            "The local service is unavailable.",
            "الخدمة المحلية غير متاحة.",
          )
        : Object.values(e.error?.errors ?? {})
            .flat()
            .join(" ") ||
          e.error?.message ||
          this.t("Speichern fehlgeschlagen.", "Could not save.", "تعذر الحفظ.");
  }
}
