import { TestBed, ComponentFixture } from "@angular/core/testing";
import { provideHttpClient } from "@angular/common/http";
import {
  HttpTestingController,
  provideHttpClientTesting,
} from "@angular/common/http/testing";
import {
  ActivatedRoute,
  convertToParamMap,
  provideRouter,
} from "@angular/router";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import {
  PlatformCompanyComponent,
  utcTimestamp,
  localDateInput,
} from "./platform-company.component";
import { Company } from "./platform-ui.service";

describe("Platform company management", () => {
  let component: PlatformCompanyComponent;
  let fixture: ComponentFixture<PlatformCompanyComponent>;
  let http: HttpTestingController;
  const company: Company = {
    id: "company",
    slug: "pilot",
    version: 1,
    status: "active",
    default_locale: "de",
    timezone: "Europe/Berlin",
    access: {
      allowed: true,
      state: "legacy",
      plan_name: null,
      starts_at: null,
      ends_at: null,
      days_remaining: null,
      blocked_permissions: [],
    },
  };
  function initial() {
    http.expectOne((r) => r.url.endsWith("/access")).flush({ data: company });
    http.expectOne((r) => r.url.endsWith("/plans")).flush({ data: [] });
    http
      .expectOne((r) => r.url.endsWith("/catalog"))
      .flush({ data: { modules: [], permissions: [], currencies: [] } });
    http
      .expectOne((r) => r.url.includes("/activity"))
      .flush({ data: [], current_page: 1, last_page: 1 });
  }
  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [PlatformCompanyComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: {
            snapshot: { paramMap: convertToParamMap({ id: "company" }) },
          },
        },
      ],
    });
    fixture = TestBed.createComponent(PlatformCompanyComponent);
    component = fixture.componentInstance;
    http = TestBed.inject(HttpTestingController);
    initial();
  });
  afterEach(() => http.verify());
  it("renders migrated historical subscriptions without a snapshot or end date", () => {
    const legacy = {
      public_id: "legacy",
      status: "active",
      kind: "paid",
      starts_at: "2025-01-01T00:00:00Z",
      ends_at: null,
      reason: null,
      plan_snapshot: null,
    };
    component.company.set({ ...company, subscriptions: [legacy] });
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain("Previous record");
    expect(component.changeable(legacy)).toBe(false);
    expect(component.licenseState(legacy)).toBe("legacy");
  });
  it("requires a reason, guards duplicate clicks and sends the current version", () => {
    component.ask("Suspend", { action: "access", status: "suspended" });
    component.confirm();
    http.expectNone((r) => r.method === "POST");
    component.reason = "Customer request";
    component.confirm();
    component.confirm();
    const req = http.expectOne((r) => r.method === "POST");
    expect(req.request.body.version).toBe(1);
    expect(req.request.body.reason).toBe("Customer request");
    req.flush({ data: { ...company, version: 2, status: "suspended" } });
    http.expectOne((r) => r.url.includes("/activity")).flush({ data: [] });
    expect(component.company()?.version).toBe(2);
    expect(component.pending()).toBeNull();
  });
  it("uses the same assignment key after a lost response", () => {
    component.ask("Trial", {
      action: "subscription",
      plan_id: "plan",
      kind: "trial",
      trial_days: 14,
      starts_at: "2026-11-02T10:00:00+00:00",
    });
    component.reason = "Pilot";
    component.confirm();
    const first = http.expectOne((r) => r.method === "POST");
    const key = first.request.body.request_key;
    expect(key).toMatch(/^[0-9a-f-]{36}$/);
    first.error(new ProgressEvent("offline"));
    component.confirm();
    const retry = http.expectOne((r) => r.method === "POST");
    expect(retry.request.body.request_key).toBe(key);
    retry.flush({ data: { ...company, version: 2 } });
    http.expectOne((r) => r.url.includes("/activity")).flush({ data: [] });
  });
  it("reloads a stale version without silently retrying a mutation", () => {
    component.ask("Module", { action: "module", code: "crm", mode: "off" });
    component.reason = "Operator request";
    component.confirm();
    http
      .expectOne((r) => r.method === "POST")
      .flush({ message: "Stale" }, { status: 409, statusText: "Conflict" });
    expect(component.pending()).toBeNull();
    initial();
    http.expectNone((r) => r.method === "POST");
    expect(component.error()).toBeTruthy();
  });
  it("keeps operator permission unblocks separate from user role grants", () => {
    component.company.set({
      ...company,
      access: { ...company.access, blocked_permissions: ["finance.post"] },
    });
    component.permissionChange("finance.post");
    expect(component.pending()?.payload).toEqual({
      action: "permission",
      code: "finance.post",
      enabled: true,
    });
  });
  it("converts displayed local dates to explicit UTC without ambiguous wire timestamps", () => {
    const date = new Date("2026-11-02T12:00:00Z");
    expect(utcTimestamp(localDateInput(date))).toBe(
      "2026-11-02T12:00:00+00:00",
    );
    expect(() => utcTimestamp("invalid")).toThrow();
  });
});
