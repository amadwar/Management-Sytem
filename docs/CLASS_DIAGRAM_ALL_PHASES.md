# MDR Business Platform: Klassendiagramme aller 12 Phasen

Stand: 1. November 2026. Fachliche Gesamtarchitektur mit Abgleich zum aktuellen Code.

## So liest du die Übersicht

- **IST**: Klasse im Projekt vorhanden. Das bedeutet nicht automatisch Produktionsreife.
- **BASIS**: Klasse vorhanden, vollständiger Geschäftsablauf noch auszubauen.
- **ENTWURF**: vorgeschlagene Klasse für eine spätere Roadmap-Funktion; noch nicht implementiert. Namen und Beziehungen sind Designvorschläge.
- **JSON / TABELLE**: vorhandene Datenstruktur, aber keine eigenständige PHP-Klasse.
- `1` = genau eins, `0..1` = optional, `0..*` = beliebig viele, `1..*` = mindestens eins.
- Durchgezogene Linien zeigen Zuordnungen; gestrichelte Pfeile zeigen Nutzung/Abhängigkeit. Ein schwarzer Diamant bezeichnet eingebettete Bestandteile.

Die Diagramme zeigen fachliche Klassen mit ausgewählten Attributen. Controller, Requests, Resources, Framework-Klassen und UI-Komponenten sind bewusst nicht einzeln aufgelistet. Beziehungen können aus Fremdschlüsseln stammen, auch wenn keine eigene Eloquent-Beziehungsmethode existiert. Kardinalitäten späterer Phasen sind vorgeschlagen.

## 1. Gesamtübersicht: zentrale Klassen und Modulgrenzen

Dieses erste Diagramm ist eine vereinfachte Landkarte. Die vollständige Zuordnung folgt in den Detaildiagrammen.

```mermaid
classDiagram
direction TB
class Tenant {
  <<P1_IST>>
  slug
  status
}
class User {
  <<P1_IST>>
}
class Subscription {
  <<P1_BASIS>>
}
class CrmCustomer {
  <<P2_IST>>
}
class SalesDocument {
  <<P3_IST>>
  kind : quote_order_invoice
}
class CatalogItem {
  <<P4_IST>>
}
class Warehouse {
  <<P4_IST>>
}
class PurchaseOrder {
  <<P4_IST>>
}
class JournalEntry {
  <<P5_IST>>
}
class Employee {
  <<P6_ENTWURF>>
}
class Delivery {
  <<P7_ENTWURF>>
}
class IntegrationConnection {
  <<P8_ENTWURF>>
}
class Workflow {
  <<P9_ENTWURF>>
}
class MobileApiClient {
  <<P10_ENTWURF>>
}
class AnalyticsService {
  <<P11_ENTWURF>>
}
class EnterpriseIdentityProvider {
  <<P12_ENTWURF>>
}
Tenant "1" -- "0..*" User : Benutzer
Tenant "1" -- "0..*" Subscription : Abos
Tenant "1" -- "0..*" CrmCustomer : Kunden
CrmCustomer "0..1" -- "0..*" SalesDocument : Dokumente
SalesDocument ..> CatalogItem : optionale Positionen
Warehouse ..> CatalogItem : Bestand
PurchaseOrder ..> Warehouse : Wareneingang
JournalEntry ..> SalesDocument : Buchungsquelle
Employee ..> User : optionaler Zugang
Delivery ..> SalesDocument : Auftrag
IntegrationConnection ..> SalesDocument : Synchronisation
Workflow ..> SalesDocument : Ausloeser und Aktionen
MobileApiClient ..> Delivery : REST API
AnalyticsService ..> SalesDocument : Auswertung
EnterpriseIdentityProvider ..> User : SSO
```

**Mandantengrenze:** Alle firmeneigenen Geschäftsdaten gehören zu einem `Tenant`. Die Linien zu jedem einzelnen Modul sind oben aus Platzgründen weggelassen. Globale Stammdaten wie Länder, Währungen, Moduldefinitionen und Tarifdefinitionen werden gemeinsam genutzt. Plattformadministratoren sind `User` mit `tenant_id = null`, keine eigene Klasse.

| Phase | Inhalt | Stand |
|---|---|---|
| 1 | SaaS-Kern, Firmen, Rechte, Module, Abo-Grundlagen | Implementiert; Abo-Verkauf und Betriebsreife weiter auszubauen |
| 2 | CRM, Kunden, Kontakte, Leads, Chancen, Tickets | Implementiert |
| 3 | Angebote, Aufträge, Rechnungen, Zahlungen, PDF | Implementiert |
| 4 | Lager und Einkauf | Implementiert |
| 5 | Operative Finanzen | Implementiert; landesspezifische Compliance und Betrieb separat |
| 6 | Personal | Geplant |
| 7 | Logistik und Zustellung | Geplant, optionales Branchenmodul |
| 8 | E-Commerce-Anbindungen | Geplant |
| 9 | Workflows und Automatisierung | Geplant |
| 10 | Mobile Anwendungen | Geplant, nach Bedarf |
| 11 | KI und Analytik | Geplant, nach ausreichender Datengrundlage |
| 12 | Enterprise und Skalierung | Geplant; grundlegende Betriebssicherheit schon vor Verkauf erforderlich |

## 2. Phase 1: Firmen, Benutzer und Berechtigungen — IST

```mermaid
classDiagram
direction LR
class Tenant {
  public_id : UUID
  slug : string
  status : TenantStatus
  default_locale : string
  timezone : string
}
class Organization {
  legal_name : string
  tax_number : string
  address : string
}
class User {
  email : string
  status : UserStatus
  is_platform_admin : bool
  hasPermission(code) bool
}
class Branch {
  name : string
  code : string
  is_active : bool
}
class Role {
  code : string
  is_system : bool
}
class Permission {
  code : string
  module_code : string
}
class TenantSetting {
  key : string
  value : JSON
}
class AuditLog {
  action : string
  auditable_type : string
  auditable_id : integer
  metadata : JSON
}
Tenant "1" -- "0..1" Organization
Tenant "0..1" -- "0..*" User
Tenant "1" -- "0..*" Branch
Tenant "1" -- "0..*" Role
User "0..*" -- "0..*" Role : role_user
Role "0..*" -- "0..*" Permission : permission_role
Tenant "1" -- "0..*" TenantSetting
Tenant "0..1" -- "0..*" AuditLog
User "0..1" -- "0..*" AuditLog : Akteur
```

Die Firmenerstellung legt eine primäre `Organization` an. `0..1` zeigt die technisch optionale Beziehung, solange noch kein Organisationsdatensatz existiert. Globale Audit-Ereignisse können ohne Mandant oder Benutzer entstehen.

### Module, Tarife und Stammdaten

```mermaid
classDiagram
direction LR
class Tenant
class Module {
  code : string
  is_core : bool
}
class TenantModule {
  enabled : bool
  configuration : JSON
}
class Subscription {
  <<BASIS>>
  status : string
  starts_at : datetime
  ends_at : datetime
  auto_renew : bool
}
class Plan {
  <<BASIS>>
  code : string
  monthly_price : decimal
  annual_price : decimal
}
class Feature {
  <<BASIS>>
  code : string
  type : string
}
class Country
class City
class Currency {
  code : string
  decimal_places : integer
}
class Language {
  code : string
  direction : string
}
class Organization
class Branch
Tenant "1" -- "0..*" TenantModule
Module "1" -- "0..*" TenantModule
Tenant "1" -- "0..*" Subscription
Plan "1" -- "0..*" Subscription
Plan "0..*" -- "0..*" Feature : Pivot mit value
Country "1" -- "0..*" City
Organization --> Country : country_id
Organization --> Currency : currency_id
Branch --> Country : country_id
Branch --> City : city_id
Tenant ..> Language : default_locale Code
```

`Plan`, `Feature` und `Subscription` bilden die Abo-Datenbasis. Daraus folgt noch kein implementierter Checkout, keine automatische Abbuchung und kein vollständiger Kündigungsablauf. `Language` wird über Sprachcodes genutzt; die gestrichelte Linie behauptet keinen Fremdschlüssel.

## 3. Phase 2: CRM — IST

```mermaid
classDiagram
direction LR
class CrmCustomer {
  type : person_or_company
  name : string
  status : CustomerStatus
  assigned_to : user_id
}
class CrmContact {
  name : string
  email : string
  is_primary : bool
}
class CrmNote {
  body : text
}
class CrmActivity {
  type : ActivityType
  subject : string
  occurred_at : datetime
}
class CrmTag {
  name : string
  color : string
}
class CrmLead {
  stage : LeadStage
  estimated_value : decimal
  converted_at : datetime
}
class CrmOpportunity {
  title : string
  stage : string
  value : decimal
  probability : integer
}
class CrmTicket {
  type : ticket_or_complaint
  status : string
  priority : string
  resolution : text
}
class User
CrmCustomer "1" -- "0..*" CrmContact
CrmCustomer "1" -- "0..*" CrmNote
CrmCustomer "1" -- "0..*" CrmActivity
CrmCustomer "0..*" -- "0..*" CrmTag : crm_customer_tag
CrmLead "0..*" --> "0..1" CrmCustomer : converted_customer_id
CrmCustomer "1" -- "0..*" CrmOpportunity
CrmCustomer "1" -- "0..*" CrmTicket
CrmCustomer --> User : optional zugewiesen
CrmLead --> User : optional zugewiesen
CrmNote --> User : Autor
CrmActivity --> User : Akteur
```

Personen und Firmen sind Varianten von `CrmCustomer`; Beschwerden und Tickets Varianten von `CrmTicket`. CSV-Import, Export und Berichte sind Funktionen des `WorkspaceController`, keine zusätzlichen persistenten Klassen.

## 4. Phase 3: Verkauf und Rechnungen — IST

```mermaid
classDiagram
direction LR
class SalesDocument {
  kind : quote_order_invoice
  number : string
  status : string
  source_id : optional_id
  currency_code : string
  currency_precision : integer
  total : decimal
  version : integer
  customer_snapshot : JSON
  seller_snapshot : JSON
}
class DocumentLine {
  <<JSON>>
  catalog_item_id : optional_UUID
  description : string
  quantity : decimal
  unit_price : decimal
  discount_percent : decimal
  tax_percent : decimal
}
class SalesSequence {
  <<TABELLE>>
  tenant_id : integer
  kind : string
  year : integer
  last_number : integer
}
class SalesPayment {
  amount : decimal
  paid_at : date
  method : string
  idempotency_key : UUID
}
class SalesDocumentEvent {
  action : string
  details : JSON
}
class CatalogItem {
  type : product_or_service
  sku : string
  price : decimal
  currency_code : string
}
class CrmCustomer
class SalesWorkflow {
  save()
  transition()
  convert()
  pay()
}
class DocumentTotals
class DocumentKind {
  <<enumeration>>
  quote
  order
  invoice
}
CrmCustomer "0..1" -- "0..*" SalesDocument
SalesDocument "1" *-- "1..*" DocumentLine : lines JSON
DocumentLine ..> CatalogItem : optionaler Katalogverweis
SalesDocument "1" -- "0..*" SalesPayment
SalesDocument "1" -- "0..*" SalesDocumentEvent
SalesDocument "0..1" --> "0..*" SalesDocument : Quelle zu Folgedokument
SalesWorkflow ..> SalesDocument
SalesWorkflow ..> SalesSequence : Nummer reservieren
SalesWorkflow ..> DocumentTotals : exakt berechnen
SalesWorkflow ..> DocumentKind : Statusregeln
```

**Keine drei separaten Dokumentklassen:** Angebot, Auftrag und Rechnung sind `SalesDocument` mit unterschiedlichem `kind`. Der Workflow erlaubt Angebot → Auftrag → Rechnung. Wiederholte Konvertierung liefert denselben Folgedatensatz; ein Unique-Constraint schützt die Kombination Mandant, Quelle und Zieltyp. Die Selbstbeziehung zeigt die allgemeine Datenstruktur, nicht beliebig erlaubte Konvertierungen.

`DocumentLine` ist hier nur der Name für ein Element im JSON-Feld `lines`; `SalesSequence` bezeichnet die vorhandene Tabelle `sales_sequences`. Beide sind keine PHP-Modelle. PDF-Erzeugung läuft über `SalesDocumentController`, Blade und mPDF. Zahlungen dokumentieren Geldeingänge, sie lösen keine Bank- oder Kartentransaktion aus.

## 5. Phase 4: Lager und Einkauf — IST

```mermaid
classDiagram
direction LR
class CatalogItem
class InventoryItemProfile {
  minimum_quantity : decimal
}
class ItemCategory
class UnitOfMeasure
class ItemIdentifier {
  type : barcode_or_qr
  value : string
}
class Warehouse
class Supplier
class StockBalance {
  quantity : decimal
  version : integer
}
class StockMovement {
  quantity_delta : decimal
  quantity_after : decimal
}
class InventoryDocument {
  kind : adjustment_stocktake_transfer_request_order_receipt
  number : string
  status : string
  version : integer
}
class InventoryLine {
  quantity : decimal
  received_quantity : decimal
  stock_version : integer
}
CatalogItem "1" -- "0..1" InventoryItemProfile
InventoryItemProfile --> UnitOfMeasure
InventoryItemProfile --> ItemCategory
CatalogItem "1" -- "0..*" ItemIdentifier
Warehouse "1" -- "0..*" StockBalance
CatalogItem "1" -- "0..*" StockBalance
Warehouse "1" -- "0..*" StockMovement
StockMovement --> CatalogItem
StockMovement --> InventoryDocument
InventoryDocument --> Warehouse : Quelle und optional Ziel
InventoryDocument --> Supplier : Bestellung
InventoryDocument "1" *-- "1..*" InventoryLine
InventoryDocument --> InventoryDocument : Anforderung oder Bestellung als Quelle
InventoryLine --> CatalogItem
InventoryLine --> InventoryLine : Bestellposition als Quelle
```

Die fachlichen Belegarten PurchaseRequest, PurchaseOrder, GoodsReceipt, Stocktake und StockTransfer werden durch `InventoryDocument.kind` und `InventoryLine` umgesetzt. Die Gesamtübersicht verwendet dafür weiterhin fachliche Namen. Kategorien, Einheiten, Kennungen, Lieferanten, Lager, Bestände und Bewegungen sind implementiert. Inventur, Transfer, Korrektur und Wareneingang erzeugen atomare Bewegungen. Siehe `PHASE4_INVENTORY.md` für Zustände, Berechtigungen und Grenzen.

## 6. Phase 5: Operative Finanzen — IST

```mermaid
classDiagram
direction LR
class FinanceAccount {
  currency_code : string
  type : asset_liability_equity_revenue_expense
  is_cash : boolean
}
class JournalEntry {
  entry_date : date
  status : draft_posted_cancelled
  kind : journal_income_expense_commission_opening_invoice_collection_reversal
}
class JournalLine {
  debit : decimal
  credit : decimal
  reconciled_at : date
  statement_reference : string
}
class FinancePeriod {
  closed_through : date
  last_number : integer
}
class FinanceService
class FinancialReports
class SalesDocument
class SalesPayment
Tenant "1" -- "0..*" FinanceAccount
Tenant "1" -- "0..1" FinancePeriod
Tenant "1" -- "0..*" JournalEntry
JournalEntry "1" *-- "2..*" JournalLine
FinanceAccount "1" -- "0..*" JournalLine
JournalEntry "0..1" --> "0..1" SalesDocument : Rechnungsbuchung
JournalEntry "0..1" --> "0..1" SalesPayment : Zahlungsbuchung
JournalEntry "0..1" --> "0..1" JournalEntry : Storno_von
FinanceService ..> JournalEntry : erstellt_bucht_storniert
FinanceService ..> FinancePeriod : sperrt
FinancialReports ..> JournalLine : wertet_gebuchte_Zeilen_aus
```

Einnahmen, Ausgaben und Provisionen verwenden JournalEntry-Arten statt paralleler Geldbestände. Rechnungen und vorhandene SalesPayments werden einmalig verknüpft; es entstehen keine zweiten Zahlungen. Salden und Berichte sind pro Währung getrennt. Korrekturen erfolgen über eigene Stornobuchungen. Abgleichsdaten gehören zu den Kassen-/Bankzeilen; Periodenabschluss sperrt rückdatierte Buchungen.

Der frühere Entwurf enthielt zusätzliche Vorschläge: Wallet, WalletTransaction, TaxRule, separate Collection und automatische Provisionsberechnung. Diese sind **weiterhin ENTWURF**, keine implementierten Klassen. Umfang, API, Grenzen und Upgrade: [PHASE5_FINANCE.md](PHASE5_FINANCE.md).

## 7. Phase 6: Personal — ENTWURF

```mermaid
classDiagram
direction LR
class Employee {
  personnel_number : string
  status : string
}
class Department
class JobPosition
class EmploymentContract
class AttendanceRecord
class LeaveRequest
class EmployeeDocument
class User {
  <<IST_P1>>
}
Department "0..1" --> "0..*" Department : Unterabteilungen
Department "1" -- "0..*" Employee
JobPosition "1" -- "0..*" Employee
Employee "1" -- "0..*" EmploymentContract
Employee "1" -- "0..*" AttendanceRecord
Employee "1" -- "0..*" LeaveRequest
Employee "1" -- "0..*" EmployeeDocument
Employee "0..1" -- "0..1" User : optionales Benutzerkonto
```

Mitarbeiter und Login sind getrennte Konzepte. Die Personalakte wird durch Employee und seine Dokumente/Verträge abgebildet. Erweiterte Lohnabrechnung ist laut Roadmap landesspezifisch, daher hier nicht als fertiges universelles Modell vorgesehen.

## 8. Phase 7: Logistik und Zustellung — ENTWURF, optional

```mermaid
classDiagram
direction LR
class Courier
class Vehicle
class DeliveryZone
class GeoFence
class DeliveryRoute
class RouteStop
class Delivery {
  status : string
  scheduled_at : datetime
}
class TrackingEvent
class ProofOfDelivery {
  photo_ref : string
  signature_ref : string
  otp_verified_at : datetime
}
class CodCollection {
  amount : decimal
  settlement_status : string
}
class SalesDocument {
  <<IST_P3>>
}
DeliveryRoute --> Courier
DeliveryRoute --> Vehicle
DeliveryRoute "1" *-- "1..*" RouteStop
RouteStop --> Delivery
Delivery --> DeliveryZone
DeliveryZone "1" -- "0..*" GeoFence
Delivery "0..*" --> "0..1" SalesDocument : Verkaufsauftrag
Delivery "1" -- "0..*" TrackingEvent
Delivery "1" -- "0..1" ProofOfDelivery
Delivery "1" -- "0..1" CodCollection
```

Zuordnung und Touren decken Verteilung und Planung ab. Ein Courier kann später mit User/Employee verknüpft werden. COD bedeutet Nachnahme; die Abrechnung muss mit Phase 5 abgestimmt werden. Fotos und Unterschriften gehören in geschützten Dateispeicher, ihre Referenzen in das Fachmodell.

## 9. Phase 8: E-Commerce-Anbindungen — ENTWURF

```mermaid
classDiagram
direction LR
class IntegrationConnection {
  provider : string
  status : string
}
class CommerceConnector {
  <<interface>>
  syncOrders()
  syncCustomers()
  syncProducts()
}
class ShopifyConnector
class WooCommerceConnector
class SallaConnector
class ZidConnector
class MerchantApiCredential
class WebhookSubscription
class WebhookEvent
class ExternalObjectMapping
class SyncJob
class IntegrationError
class SpreadsheetImportJob
CommerceConnector <|.. ShopifyConnector
CommerceConnector <|.. WooCommerceConnector
CommerceConnector <|.. SallaConnector
CommerceConnector <|.. ZidConnector
IntegrationConnection ..> CommerceConnector
IntegrationConnection "1" -- "0..*" ExternalObjectMapping
IntegrationConnection "1" -- "0..*" SyncJob
SyncJob "1" -- "0..*" IntegrationError
IntegrationConnection "1" -- "0..*" WebhookSubscription
WebhookSubscription "1" -- "0..*" WebhookEvent
WebhookEvent ..> SyncJob
MerchantApiCredential ..> IntegrationConnection
SpreadsheetImportJob ..> ExternalObjectMapping
```

`ExternalObjectMapping` verbindet externe IDs mit `CrmCustomer`, `CatalogItem` oder `SalesDocument`. Zugangsdaten müssen geschützt gespeichert werden. Die genannten Anbieter sind Roadmap-Ziele, keine bereits funktionierenden Integrationen.

## 10. Phase 9: Workflows und Automatisierung — ENTWURF

```mermaid
classDiagram
direction LR
class Workflow
class WorkflowTrigger
class WorkflowCondition
class WorkflowAction
class WorkflowRun
class ActionRun
class RetryPolicy
class NotificationChannel {
  type : email_sms_whatsapp_telegram
}
class AutomationConnector {
  provider : n8n_make_zapier
}
Workflow "1" *-- "1..*" WorkflowTrigger
Workflow "1" *-- "0..*" WorkflowCondition
Workflow "1" *-- "1..*" WorkflowAction
Workflow "1" -- "0..*" WorkflowRun
WorkflowRun "1" *-- "0..*" ActionRun
ActionRun --> WorkflowAction
WorkflowAction --> RetryPolicy
WorkflowAction ..> NotificationChannel
WorkflowAction ..> AutomationConnector
```

Der Workflow Builder ist eine Oberfläche über diesem Modell. Trigger können interne Ereignisse, Zeitpläne oder Webhooks sein. Aktionen laufen als Jobs; externe Nachrichten und Integrationen benötigen zusätzlich passende Konten und Berechtigungen.

## 11. Phase 10: Mobile Anwendungen — ENTWURF

```mermaid
classDiagram
direction LR
class MobileApp {
  role : employee_courier_customer_merchant
}
class MobileSession
class MobileApiClient
class DeviceRegistration
class PushNotificationService
class OfflineSyncQueue
class RestApi {
  <<IST_BACKEND>>
}
MobileApp *-- MobileSession
MobileApp *-- MobileApiClient
MobileApp *-- OfflineSyncQueue
MobileApiClient ..> RestApi
MobileSession --> DeviceRegistration
PushNotificationService ..> DeviceRegistration
OfflineSyncQueue ..> MobileApiClient
```

Hier sind Client-/Serviceklassen statt neuer Geschäftsentitäten gemeint. Flutter-Apps verwenden dieselben Kunden, Aufträge und Lieferungen im Backend. Device-Registrierung, Push und Offline-Synchronisation sind vorgeschlagene Ergänzungen; der konkrete Bedarf entscheidet. Es müssen nicht vier separate Apps entstehen.

## 12. Phase 11: KI und Analytik — ENTWURF

```mermaid
classDiagram
direction LR
class AnalyticsService
class AnalyticsDataset
class ModelVersion
class PredictionRun
class DemandForecast
class EtaPrediction
class ResourceRecommendation
class AnomalyAlert
class CustomerPerformanceReport
class AssistantConversation
class AssistantMessage
class AiReportService
AnalyticsService ..> AnalyticsDataset
PredictionRun --> AnalyticsDataset
PredictionRun --> ModelVersion
PredictionRun ..> DemandForecast
PredictionRun ..> EtaPrediction
PredictionRun ..> ResourceRecommendation
PredictionRun ..> AnomalyAlert
AnalyticsService ..> CustomerPerformanceReport
AssistantConversation "1" *-- "0..*" AssistantMessage
AiReportService ..> AnalyticsService
AiReportService ..> AssistantConversation
```

Verkaufs-, Kunden-, Lager- und gegebenenfalls Lieferdaten liefern die Grundlage. Datensätze und KI-Zugriffe müssen die Mandantengrenze respektieren. Diese Klassen definieren weder einen ausgewählten KI-Anbieter noch bereits trainierte Modelle.

## 13. Phase 12: Enterprise und Skalierung — ENTWURF

```mermaid
classDiagram
direction LR
class EnterpriseIdentityProvider
class SsoIdentity
class FeatureFlag
class TenantFlagOverride
class ObservabilityService
class BackupPolicy
class BackupRun
class RestoreRun
class DisasterRecoveryPlan
class ApiGatewayPolicy
class User {
  <<IST_P1>>
}
class Tenant {
  <<IST_P1>>
}
Tenant "1" -- "0..*" EnterpriseIdentityProvider
EnterpriseIdentityProvider "1" -- "0..*" SsoIdentity
SsoIdentity --> User
FeatureFlag "1" -- "0..*" TenantFlagOverride
Tenant "1" -- "0..*" TenantFlagOverride
BackupPolicy "1" -- "0..*" BackupRun
BackupRun "1" -- "0..*" RestoreRun
DisasterRecoveryPlan ..> RestoreRun
ObservabilityService ..> BackupRun
ApiGatewayPolicy ..> Tenant
```

Diese Klassen sind mögliche Konfigurations-/Betriebsmodelle und müssen nicht alle Datenbanktabellen werden. Horizontale Skalierung, Hochverfügbarkeit, Performance und eine mögliche spätere Service-Aufteilung sind Deployment-Entscheidungen, keine Fachklassen. Grundlegende Backups, Monitoring und sichere Zugänge werden bereits für erste Produktivkunden benötigt und sollten nicht bis Phase 12 warten.

## 14. Technische Umsetzung und zusätzliche Module

Aktueller Anfrageweg: Angular → REST API `/api/v1` → Authentifizierung/Mandantenkontext/Berechtigungen → FormRequest → Controller → Application-/Domain-Logik → Eloquent/PostgreSQL → API Resource.

`TenantContext` und das Trait `BelongsToTenant` bilden technische Grundlagen der Isolation. `CreateTenantAction` verwendet `CreateTenantData` für das Firmen-Onboarding. `AuditLogger` schreibt `AuditLog`. Die Verkaufsregeln liegen in `SalesWorkflow`, `DocumentTotals` und `DocumentKind`. Nicht alle älteren CRM-Abläufe sind bereits in eigene Application-Klassen ausgelagert.

**Projects** wird in der Roadmap als mögliches Modul und in Branchenbeispielen genannt, aber keiner der zwölf nummerierten Phasen verbindlich zugeordnet. Ein späterer Entwurf könnte `Project`, `ProjectTask`, `ProjectMember` und `TimeEntry` enthalten. Diese Klassen sind nicht implementiert und werden hier keiner erfundenen Phase zugeordnet. **Support** wird aktuell teilweise durch CRM-Tickets abgedeckt; ein eigenständiges Supportmodul wäre eine gesonderte Entscheidung.

## 15. Quellen und Grenzen

- Roadmap: `C:/Users/Madwar/OneDrive/Desktop/MDR_Business_SaaS_Platform_Roadmap_AR_FIXED.pdf`, alle 8 Seiten geprüft; Phasenliste auf Seiten 4–5.
- Aktueller Code: `backend/app/Models`, `backend/app/Domain`, `backend/app/Application` sowie Sales-/CRM-Migration vom 10.09.2026.
- Ergänzende Projektdokumentation: `docs/ARCHITECTURE.md`, `docs/PHASE3_SALES.md` und `docs/PHASE3_VALIDATION_REPORT.md`.

Dies ist eine Übersicht über den gesamten fachlichen Umfang, kein vollständiges UML-Reverse-Engineering jeder technischen Hilfsklasse. Phase 1–5 wurden mit dem Code abgeglichen; Phase 6–12 bleiben ein konzeptioneller Ausbauplan. Implementiert bedeutet nicht automatisch landesspezifische Compliance oder Produktionsfreigabe.
